<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Sales\Http\Concerns\ReportsSalesRuleBreaks;
use App\Modules\Sales\Models\CreditNote;
use App\Modules\Sales\Models\ReceiptAllocation;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Sales\Services\CreditNoteService;
use App\Modules\Sales\Services\InvoiceService;
use App\Modules\Sales\Services\SalesTrail;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    use ReportsSalesRuleBreaks, ResolvesCompany;

    public function __construct(private InvoiceService $invoices, private CreditNoteService $credits) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $status = (string) $request->query('status', '');
        $invoices = SalesInvoice::with(['customer:id,name', 'lines.product:id,name', 'order:id,number'])
            ->when($status === 'unpaid', fn ($q) => $q->where('status', SalesInvoice::POSTED)->whereRaw('total - paid_amount - credited_amount > 0'))
            ->when(in_array($status, [SalesInvoice::DRAFT, SalesInvoice::POSTED], true), fn ($q) => $q->where('status', $status))
            ->orderByDesc('id')->paginate(15)->withQueryString();

        return Inertia::render('sales/Invoices', [
            'filters' => ['status' => $status], 'statuses' => ['unpaid', SalesInvoice::DRAFT, SalesInvoice::POSTED],
            'invoices' => $invoices->through(fn (SalesInvoice $i) => [
                'id' => $i->id, 'number' => $i->number, 'customer' => $i->customer?->name, 'order' => $i->order?->number, 'date' => $i->invoice_date->toDateString(), 'due' => $i->due_date->toDateString(),
                'status' => $i->status, 'subtotal' => (string) $i->subtotal, 'tax' => (string) $i->tax_total, 'total' => (string) $i->total, 'paid' => (string) $i->paid_amount,
                'credited' => (string) $i->credited_amount, 'balance' => $i->balance(), 'overdue' => $i->status === SalesInvoice::POSTED && bccomp($i->balance(), '0', 2) > 0 && $i->due_date->lt(now($company->timezone)->startOfDay()),
                'lines' => $i->lines->map(fn ($l) => ['id' => $l->id, 'name' => $l->product->name ?? '', 'quantity' => (string) $l->quantity, 'credited' => (string) $l->credited_quantity, 'price' => (string) $l->unit_price, 'amount' => (string) $l->amount])->all(),
            ]),
            'today' => now($company->timezone)->toDateString(),
        ]);
    }

    /**
     * Invoicing an order opens the same sheet a saved invoice shows. Only orders with delivered goods not yet
     * invoiced are offered, each with what the invoice would bill; ?order= picks one up front.
     */
    public function create(Request $request): Response
    {
        $company = $this->company();
        $orders = [];
        foreach (SalesOrder::with(['customer:id,name', 'lines.product'])->whereIn('status', [SalesOrder::APPROVED, SalesOrder::PARTIALLY_DELIVERED, SalesOrder::DELIVERED])->orderBy('number')->get() as $o) {
            $lines = [];
            foreach ($o->lines as $l) {
                $qty = $this->invoices->invoiceable($l);
                if (bccomp($qty, '0', 4) > 0) {
                    $lines[] = ['name' => $l->product->name ?? '', 'sku' => $l->product->sku ?? '', 'quantity' => $qty, 'price' => (string) $l->unit_price, 'tax_rate' => (string) $l->tax_rate];
                }
            }
            if ($lines !== []) {
                $orders[] = ['id' => $o->id, 'number' => $o->number, 'customer' => $o->customer?->name, 'lines' => $lines];
            }
        }

        return Inertia::render('sales/Invoice', [
            'invoice' => null, 'orders' => $orders, 'order_id' => (string) $request->query('order', ''),
            'today' => now($company->timezone)->toDateString(),
        ]);
    }

    public function creditNotes(): Response
    {
        $notes = CreditNote::with('invoice.customer:id,name')->orderByDesc('id')->paginate(15);

        return Inertia::render('sales/CreditNotes', ['notes' => $notes->through(fn (CreditNote $n) => [
            'id' => $n->id, 'number' => $n->number, 'invoice' => $n->invoice->number ?? '', 'customer' => $n->invoice->customer->name ?? '', 'date' => $n->note_date->toDateString(),
            'reason' => $n->reason, 'subtotal' => (string) $n->subtotal, 'tax' => (string) $n->tax_total, 'total' => (string) $n->total,
        ])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['sales_order_id' => ['required', 'integer'], 'invoice_date' => ['required', 'date']]);
        $order = SalesOrder::query()->whereKey($data['sales_order_id'])->firstOrFail();
        $company = $this->company();
        $invoice = $this->guard(fn () => $this->invoices->createFromOrder($company, $this->user($request), $order, CarbonImmutable::parse($data['invoice_date'], $company->timezone)), 'sales_order_id');
        Toast::success("Created draft {$invoice->number}. Post it to put it on the customer's account.");

        return to_route('sales.invoices.show', $invoice);
    }

    public function show(SalesInvoice $invoice, SalesTrail $trail): Response
    {
        $company = $this->company();
        $invoice->load(['customer:id,name', 'lines.product:id,name', 'order:id,number']);
        $lines = [];
        foreach ($invoice->lines as $l) {
            $lines[] = ['id' => $l->id, 'order_line_id' => $l->sales_order_line_id, 'name' => $l->product->name ?? '', 'quantity' => (string) $l->quantity, 'credited' => (string) $l->credited_quantity, 'price' => (string) $l->unit_price, 'amount' => (string) $l->amount];
        }
        $notes = [];
        foreach (CreditNote::where('sales_invoice_id', $invoice->id)->orderBy('id')->get() as $n) {
            $notes[] = ['id' => $n->id, 'number' => $n->number, 'date' => $n->note_date->toDateString(), 'reason' => $n->reason, 'total' => (string) $n->total];
        }
        $payments = [];
        foreach (ReceiptAllocation::with('receipt:id,number,receipt_date')->where('sales_invoice_id', $invoice->id)->orderBy('id')->get() as $a) {
            $payments[] = ['number' => $a->receipt->number ?? '', 'date' => $a->receipt?->receipt_date->toDateString(), 'amount' => (string) $a->amount];
        }

        return Inertia::render('sales/Invoice', [
            'invoice' => [
                'id' => $invoice->id, 'number' => $invoice->number, 'customer' => $invoice->customer?->name, 'customer_id' => $invoice->contact_id,
                'order' => $invoice->order ? ['id' => $invoice->order->id, 'number' => $invoice->order->number] : null, 'date' => $invoice->invoice_date->toDateString(), 'due' => $invoice->due_date->toDateString(),
                'status' => $invoice->status, 'subtotal' => (string) $invoice->subtotal, 'tax' => (string) $invoice->tax_total, 'total' => (string) $invoice->total, 'paid' => (string) $invoice->paid_amount,
                'credited' => (string) $invoice->credited_amount, 'balance' => $invoice->balance(), 'notes' => $invoice->notes, 'journal' => $invoice->journal_number,
                'overdue' => $invoice->status === SalesInvoice::POSTED && bccomp($invoice->balance(), '0', 2) > 0 && $invoice->due_date->lt(now($company->timezone)->startOfDay()),
                'lines' => $lines, 'credit_notes' => $notes, 'payments' => $payments, 'trail' => $trail->forInvoice($invoice),
            ],
            'today' => now($company->timezone)->toDateString(),
            // A draft edits in place; its lines can only be lines of its own order, up to what is open to bill.
            'orderLines' => $invoice->status === SalesInvoice::DRAFT && $invoice->sales_order_id ? $this->orderLines($invoice) : [],
        ]);
    }

    /** @return list<array{id: int, sku: string, name: string, unit: string|null, open: string, price: string, tax_rate: string}> */
    private function orderLines(SalesInvoice $invoice): array
    {
        $mine = $invoice->lines->groupBy('sales_order_line_id')->map(fn ($g) => $g->reduce(fn (string $s, $l) => bcadd($s, (string) $l->quantity, 4), '0'));
        $out = [];
        foreach (SalesOrderLine::with(['unit:id,abbreviation', 'product.salesUnit:id,abbreviation', 'product.baseUnit:id,abbreviation'])->where('sales_order_id', $invoice->sales_order_id)->orderBy('id')->get() as $l) {
            $product = $l->product;
            $out[] = [
                'id' => $l->id, 'sku' => $product->sku ?? '', 'name' => $product->name ?? '', 'unit' => ($l->unit ?? $product->salesUnit ?? $product->baseUnit)?->abbreviation,
                // Open to bill on this draft: what it bills now plus what is still uninvoiced.
                'open' => bcadd($this->invoices->invoiceable($l), (string) ($mine[$l->id] ?? '0'), 4), 'price' => (string) $l->unit_price, 'tax_rate' => (string) $l->tax_rate,
            ];
        }

        return $out;
    }

    public function update(Request $request, SalesInvoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'invoice_date' => ['sometimes', 'date'], 'due_date' => ['required', 'date', 'after_or_equal:'.($request->input('invoice_date') ?: $invoice->invoice_date->toDateString())],
            'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['sometimes', 'array', 'min:1'], 'lines.*.order_line_id' => ['required', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'], 'lines.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $this->guard(fn () => $this->invoices->update($invoice, $data), isset($data['lines']) ? 'lines' : 'status');
        Toast::success("{$invoice->number} saved.");

        return back();
    }

    public function post(Request $request, SalesInvoice $invoice): RedirectResponse
    {
        $this->guard(fn () => $this->invoices->post($this->company(), $this->user($request), $invoice));
        Toast::success("Posted {$invoice->number}.");

        return back();
    }

    public function discard(SalesInvoice $invoice): RedirectResponse
    {
        $this->guard(fn () => $this->invoices->discard($invoice));
        Toast::success('Discarded the draft invoice.');

        return to_route('sales.invoices.index');
    }

    public function credit(Request $request, SalesInvoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'note_date' => ['required', 'date'], 'reason' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'], 'lines.*.invoice_line_id' => ['required', 'integer'], 'lines.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $company = $this->company();
        $note = $this->guard(fn () => $this->credits->create($company, $this->user($request), $invoice, CarbonImmutable::parse($data['note_date'], $company->timezone), $data['reason'], $data['lines']), 'lines');
        Toast::success("Created {$note->number}.");

        return back();
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
