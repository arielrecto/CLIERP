<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Contracts\WithholdingRates;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Purchasing\Http\Concerns\ReportsRuleBreaks;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\VendorPaymentAllocation;
use App\Modules\Purchasing\Services\InvoiceService;
use App\Modules\Purchasing\Services\PurchaseTrail;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    use ReportsRuleBreaks, ResolvesCompany;

    public function __construct(private InvoiceService $service) {}

    public function index(): Response
    {

        $invoices = PurchaseInvoice::with(['vendor:id,name', 'order:id,number', 'lines.orderLine.product:id,sku,name'])->orderByDesc('id')->paginate(20);

        return Inertia::render('purchasing/Invoices', [
            'invoices' => $invoices->through(fn (PurchaseInvoice $i) => [
                'id' => $i->id, 'invoice_no' => $i->vendor_invoice_no, 'vendor' => $i->vendor?->name, 'po' => $i->order?->number, 'date' => $i->invoice_date->toDateString(),
                'due' => $i->due_date?->toDateString(), 'status' => $i->status, 'subtotal' => (string) $i->subtotal, 'vat' => (string) $i->vat, 'total' => (string) $i->total,
                'ewt_rate' => (string) $i->ewt_rate, 'ewt' => (string) $i->ewt_amount, 'net' => (string) $i->net_payable, 'issues' => $i->match_issues ?? [], 'journal' => $i->journal_number,
                'lines' => $i->lines->map(fn ($l) => ['sku' => $l->orderLine->product?->sku, 'quantity' => (string) $l->quantity, 'unit_price' => (string) $l->unit_price, 'amount' => (string) $l->amount]),
            ]),
        ]);
    }

    /** Recording a vendor bill opens the same sheet a recorded one shows; ?order= picks the order up front. */
    public function create(Request $request): Response
    {
        $company = $this->company();
        $rates = app()->bound(WithholdingRates::class) ? app(WithholdingRates::class) : null;

        return Inertia::render('purchasing/PurchaseInvoice', [
            'invoice' => null,
            'invoiceable' => PurchaseOrder::with(['vendor:id,name,withholding_atc', 'lines.product:id,sku,name'])
                ->whereIn('status', [PurchaseOrder::APPROVED, PurchaseOrder::PARTIALLY_RECEIVED, PurchaseOrder::RECEIVED])->orderBy('number')->get()
                // Fully billed orders have nothing left to invoice; a bill ahead of receipt is still allowed (it goes on hold).
                ->filter(fn (PurchaseOrder $o) => $o->lines->contains(fn ($l) => bccomp((string) $l->invoiced_quantity, (string) $l->quantity, 4) < 0))
                ->map(fn (PurchaseOrder $o) => [
                    'id' => $o->id, 'number' => $o->number, 'vendor' => $o->vendor?->name,
                    'ewt_rate' => $rates?->rateFor($company, $o->vendor?->withholding_atc),
                    'lines' => $o->lines->map(fn ($l) => [
                        'id' => $l->id, 'sku' => $l->product?->sku, 'name' => $l->product?->name, 'unit_price' => (string) $l->unit_price,
                        'accepted' => (string) $l->accepted_quantity, 'invoiced' => (string) $l->invoiced_quantity,
                        'billable' => bcsub((string) $l->accepted_quantity, (string) $l->invoiced_quantity, 4),
                    ]),
                ])->values(),
            'today' => now($company->timezone)->toDateString(),
            'order_id' => (string) $request->query('order', ''),
        ]);
    }

    public function show(PurchaseInvoice $invoice, PurchaseTrail $trail): Response
    {
        $invoice->load(['vendor:id,name', 'order:id,number', 'lines.orderLine.product:id,sku,name']);
        $lines = [];
        foreach ($invoice->lines as $l) {
            $lines[] = ['line_id' => $l->purchase_order_line_id, 'sku' => $l->orderLine->product?->sku, 'name' => $l->orderLine->product?->name, 'quantity' => (string) $l->quantity, 'unit_price' => (string) $l->unit_price, 'tax_rate' => (string) $l->tax_rate, 'amount' => (string) $l->amount];
        }
        $payments = [];
        foreach (VendorPaymentAllocation::with('payment:id,number,payment_date')->where('purchase_invoice_id', $invoice->id)->orderBy('id')->get() as $a) {
            $payments[] = ['number' => $a->payment->number ?? '', 'date' => $a->payment?->payment_date->toDateString(), 'amount' => (string) $a->amount];
        }

        return Inertia::render('purchasing/PurchaseInvoice', [
            'invoice' => [
                'id' => $invoice->id, 'invoice_no' => $invoice->vendor_invoice_no, 'vendor' => $invoice->vendor?->name, 'vendor_id' => $invoice->vendor_id,
                'order' => $invoice->order ? ['id' => $invoice->order->id, 'number' => $invoice->order->number] : null, 'date' => $invoice->invoice_date->toDateString(),
                'due' => $invoice->due_date?->toDateString(), 'status' => $invoice->status, 'subtotal' => (string) $invoice->subtotal, 'vat' => (string) $invoice->vat, 'total' => (string) $invoice->total,
                'ewt_rate' => (string) $invoice->ewt_rate, 'ewt' => (string) $invoice->ewt_amount, 'net' => (string) $invoice->net_payable, 'paid' => (string) $invoice->paid_amount,
                'balance' => $invoice->balance(), 'issues' => $invoice->match_issues ?? [], 'journal' => $invoice->journal_number, 'lines' => $lines, 'payments' => $payments,
                'trail' => $trail->forInvoice($invoice),
            ],
            // A held bill edits in place; its lines can only be lines of its own order.
            'orderLines' => $invoice->status === PurchaseInvoice::ON_HOLD ? $this->orderLines($invoice->purchase_order_id) : [],
        ]);
    }

    /** @return list<array{id: int, sku: string, name: string, unit: string|null, ordered: string, accepted: string, invoiced: string, price: string, tax_rate: string}> */
    private function orderLines(int $orderId): array
    {
        $out = [];
        foreach (PurchaseOrderLine::with(['product:id,sku,name', 'unit:id,abbreviation'])->where('purchase_order_id', $orderId)->orderBy('id')->get() as $l) {
            $out[] = [
                'id' => $l->id, 'sku' => $l->product->sku, 'name' => $l->product->name, 'unit' => $l->unit?->abbreviation, 'ordered' => (string) $l->quantity,
                'accepted' => (string) $l->accepted_quantity, 'invoiced' => (string) $l->invoiced_quantity, 'price' => (string) $l->unit_price, 'tax_rate' => (string) $l->tax_rate,
            ];
        }

        return $out;
    }

    public function update(Request $request, PurchaseInvoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'invoice_no' => ['required', 'string', 'max:60'], 'date' => ['required', 'date'], 'due_date' => ['nullable', 'date', 'after_or_equal:date'],
            'ewt_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines' => ['required', 'array', 'min:1'], 'lines.*.line_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:999999999'], 'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $data['lines'] = array_values($data['lines']);
        $invoice = $this->guard(fn () => $this->service->revise($this->company(), $invoice, $data, $this->user($request)));
        Toast::success($invoice->status === PurchaseInvoice::POSTED ? "Invoice {$invoice->vendor_invoice_no} now matches and is posted." : "Invoice {$invoice->vendor_invoice_no} saved; still on hold.");

        return back();
    }

    public function store(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'invoice_no' => ['required', 'string', 'max:60'],
            'date' => ['required', 'date'],
            'ewt_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.line_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $invoice = $this->guard(fn () => $this->service->record(
            $this->company(), $order, $data['invoice_no'], CarbonImmutable::parse($data['date']), array_values($data['lines']),
            isset($data['ewt_rate']) ? (string) $data['ewt_rate'] : null, $this->user($request),
        ), 'invoice_no');
        Toast::success($invoice->status === PurchaseInvoice::POSTED ? "Invoice {$invoice->vendor_invoice_no} matched and posted." : "Invoice {$invoice->vendor_invoice_no} is on hold: it does not match the order and receipts.");

        return to_route('purchasing.invoices.show', $invoice);
    }

    public function release(Request $request, PurchaseInvoice $invoice): RedirectResponse
    {
        $this->guard(fn () => $this->service->release($this->company(), $invoice, $this->user($request)), 'status');
        Toast::success("Invoice {$invoice->vendor_invoice_no} released and posted.");

        return back();
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
