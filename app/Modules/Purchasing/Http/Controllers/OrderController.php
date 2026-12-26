<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Models\PaymentTerm;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Products\Models\Product;
use App\Modules\Purchasing\Http\Concerns\ReportsRuleBreaks;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Services\ApprovalPolicy;
use App\Modules\Purchasing\Services\OrderService;
use App\Modules\Purchasing\Services\PurchaseTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    use ReportsRuleBreaks, ResolvesCompany;

    public function __construct(private OrderService $service, private ApprovalPolicy $policy) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $statuses = [PurchaseOrder::DRAFT, PurchaseOrder::FOR_APPROVAL, PurchaseOrder::APPROVED, PurchaseOrder::PARTIALLY_RECEIVED, PurchaseOrder::RECEIVED, PurchaseOrder::REJECTED, PurchaseOrder::CANCELLED];
        $status = in_array($request->query('status'), $statuses, true) ? (string) $request->query('status') : null;
        $q = trim((string) $request->query('q', ''));
        $user = $request->user();

        $list = PurchaseOrder::with(['vendor:id,name', 'lines.product:id,sku,name', 'lines.unit:id,abbreviation'])
            ->when($status, fn ($w) => $w->where('status', $status))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('number', 'like', "%{$q}%")->orWhereHas('vendor', fn ($v) => $v->where('name', 'like', "%{$q}%"))))
            ->orderByDesc('id')->paginate(20)->withQueryString();

        return Inertia::render('purchasing/Orders', [
            'filters' => ['q' => $q, 'status' => $status],
            'statuses' => $statuses,
            'orders' => $list->through(fn (PurchaseOrder $o) => [
                'id' => $o->id, 'number' => $o->number, 'vendor' => $o->vendor?->name, 'date' => $o->order_date->toDateString(),
                'expected' => $o->expected_date?->toDateString(), 'status' => $o->status, 'subtotal' => (string) $o->subtotal, 'tax_total' => (string) $o->tax_total,
                'total' => (string) $o->total, 'notes' => $o->notes, 'decision_note' => $o->decision_note,
                'approver' => $this->policy->requiredRule($company, (string) $o->total)?->label,
                'can_decide' => $o->status === PurchaseOrder::FOR_APPROVAL && $user instanceof User && $this->policy->canApprove($user, $company, (string) $o->total),
                'lines' => $o->lines->map(fn ($l) => [
                    'product_id' => $l->product_id, 'sku' => $l->product?->sku, 'name' => $l->product?->name, 'unit' => $l->unit?->abbreviation, 'quantity' => (string) $l->quantity,
                    'unit_price' => (string) $l->unit_price, 'tax_rate' => (string) $l->tax_rate, 'amount' => (string) $l->amount,
                    'accepted' => (string) $l->accepted_quantity, 'invoiced' => (string) $l->invoiced_quantity,
                ]),
            ]),
        ]);
    }

    /** A new order opens as the same blank sheet a saved order shows. */
    public function create(): Response
    {
        $company = $this->company();

        return Inertia::render('purchasing/PurchaseOrder', [
            'order' => null,
            'vendors' => Contact::where(['is_vendor' => true, 'is_active' => true])->orderBy('name')->get(['id', 'name', 'payment_term_id']),
            'terms' => PaymentTerm::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'products' => Product::purchaseChoices(),
            'today' => now($company->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'vendor_id' => ['required', 'integer'],
            'order_date' => ['required', 'date'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'payment_term_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer'], 'lines.*.unit_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $po = $this->guard(fn () => $this->service->create($this->company(), $this->user($request), $data));
        Toast::success("Created {$po->number}.");

        return to_route('purchasing.orders.show', $po);
    }

    public function show(Request $request, PurchaseOrder $order, PurchaseTrail $trail): Response
    {
        $company = $this->company();
        $user = $this->user($request);
        $order->load(['vendor:id,name', 'lines.product:id,sku,name', 'lines.unit:id,abbreviation']);
        $total = (string) $order->total;
        $receipts = [];
        foreach (GoodsReceipt::where('purchase_order_id', $order->id)->orderBy('id')->get() as $r) {
            $receipts[] = ['id' => $r->id, 'number' => $r->number, 'date' => $r->receipt_date->toDateString(), 'note' => $r->note];
        }
        $invoices = [];
        foreach (PurchaseInvoice::where('purchase_order_id', $order->id)->orderBy('id')->get() as $i) {
            $invoices[] = ['id' => $i->id, 'number' => $i->vendor_invoice_no, 'date' => $i->invoice_date->toDateString(), 'due' => $i->due_date?->toDateString(), 'status' => $i->status, 'total' => (string) $i->total, 'balance' => $i->balance()];
        }
        $lines = [];
        foreach ($order->lines as $l) {
            $lines[] = [
                'product_id' => $l->product_id, 'sku' => $l->product?->sku, 'name' => $l->product?->name, 'unit_id' => $l->unit_id, 'unit' => $l->unit?->abbreviation, 'quantity' => (string) $l->quantity,
                'unit_price' => (string) $l->unit_price, 'tax_rate' => (string) $l->tax_rate, 'amount' => (string) $l->amount,
                'accepted' => (string) $l->accepted_quantity, 'invoiced' => (string) $l->invoiced_quantity,
            ];
        }

        return Inertia::render('purchasing/PurchaseOrder', [
            'order' => [
                'id' => $order->id, 'number' => $order->number, 'vendor' => $order->vendor?->name, 'vendor_id' => $order->vendor_id, 'date' => $order->order_date->toDateString(),
                'expected' => $order->expected_date?->toDateString(), 'status' => $order->status, 'subtotal' => (string) $order->subtotal, 'tax_total' => (string) $order->tax_total,
                'total' => $total, 'notes' => $order->notes, 'decision_note' => $order->decision_note, 'payment_term_id' => $order->payment_term_id,
                'approver' => $this->policy->requiredRule($company, $total)?->label,
                'can_decide' => $order->status === PurchaseOrder::FOR_APPROVAL && $this->policy->canApprove($user, $company, $total),
                'lines' => $lines, 'receipts' => $receipts, 'invoices' => $invoices, 'trail' => $trail->forOrder($order),
            ],
            'terms' => PaymentTerm::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            // A draft edits in place, so it needs the same pick-lists as a new order.
            ...($order->status === PurchaseOrder::DRAFT ? [
                'vendors' => Contact::where(['is_vendor' => true, 'is_active' => true])->orderBy('name')->get(['id', 'name', 'payment_term_id']),
                'products' => Product::purchaseChoices(),
            ] : []),
        ]);
    }

    public function update(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'vendor_id' => ['sometimes', 'integer'],
            'order_date' => ['sometimes', 'date'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:'.($request->input('order_date') ?: $order->order_date->toDateString())],
            'payment_term_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['sometimes', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'integer'], 'lines.*.unit_id' => ['nullable', 'integer'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $this->guard(fn () => $this->service->update($order, $this->user($request), $data), isset($data['lines']) ? 'lines' : 'status');
        Toast::success("{$order->number} saved.");

        return back();
    }

    public function submit(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $this->guard(fn () => $this->service->submit($order, $this->user($request)), 'status');
        Toast::success("{$order->number} submitted for approval.");

        return back();
    }

    public function approve(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $this->guard(fn () => $this->service->approve($order, $this->company(), $this->user($request), $request->string('note')->toString() ?: null), 'status');
        Toast::success("{$order->number} approved.");

        return back();
    }

    public function reject(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);
        $this->guard(fn () => $this->service->reject($order, $this->company(), $this->user($request), $data['note']), 'status');
        Toast::success("{$order->number} rejected.");

        return back();
    }

    public function cancel(Request $request, PurchaseOrder $order): RedirectResponse
    {
        $this->guard(fn () => $this->service->cancel($order, $this->user($request)), 'status');
        Toast::success("{$order->number} cancelled.");

        return back();
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
