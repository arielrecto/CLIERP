<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Contracts\DeliveryRequests;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Sales\Http\Concerns\ReportsSalesRuleBreaks;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\Salesperson;
use App\Modules\Sales\Services\OrderService;
use App\Modules\Sales\Services\SalesTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OrderController extends Controller
{
    use ReportsSalesRuleBreaks, ResolvesCompany;

    public function __construct(private OrderService $service, private SalesFormData $form, private DeliveryRequests $deliveries) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $status = (string) $request->query('status', '');
        $orders = SalesOrder::with(['customer:id,name', 'lines.product.salesUnit:id,abbreviation', 'lines.product.baseUnit:id,abbreviation'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))->orderByDesc('id')->paginate(15)->withQueryString();
        $form = $this->form->for($company);
        $names = collect($form['warehouses'])->pluck('name', 'id');

        return Inertia::render('sales/Orders', [
            'filters' => ['status' => $status], 'statuses' => [SalesOrder::DRAFT, SalesOrder::APPROVED, SalesOrder::PARTIALLY_DELIVERED, SalesOrder::DELIVERED, SalesOrder::CANCELLED],
            'orders' => $orders->through(fn (SalesOrder $o) => [
                'id' => $o->id, 'number' => $o->number, 'customer' => $o->customer?->name, 'date' => $o->order_date->toDateString(), 'delivery_date' => $o->delivery_date?->toDateString(),
                'status' => $o->status, 'warehouse' => $o->warehouse_id ? ($names[$o->warehouse_id] ?? null) : null, 'address' => $o->delivery_address, 'notes' => $o->notes, 'from_quote' => $o->quotation_id !== null, 'salesperson' => $o->salesperson_id,
                'subtotal' => (string) $o->subtotal, 'tax' => (string) $o->tax_total, 'total' => (string) $o->total, 'lines' => SalesFormData::lines($o),
            ]),
            'viaLogistics' => $this->deliveries->enabledFor($company),
        ]);
    }

    /** A new order opens as the same blank sheet a saved order shows. */
    public function create(): Response
    {
        $company = $this->company();

        return Inertia::render('sales/SalesOrder', [
            'order' => null,
            ...$this->form->for($company), 'salespeople' => Salesperson::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'viaLogistics' => $this->deliveries->enabledFor($company), 'today' => now($company->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'contact_id' => ['required', 'integer'], 'salesperson_id' => ['nullable', 'integer', Rule::exists('salespeople', 'id')->where('company_id', $this->company()->id)->where('is_active', true)], 'order_date' => ['required', 'date'], 'delivery_date' => ['nullable', 'date', 'after_or_equal:order_date'], 'warehouse_id' => ['nullable', 'integer'],
            'delivery_address' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'], 'lines.*.product_id' => ['required', 'integer'], 'lines.*.unit_id' => ['nullable', 'integer'], 'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $order = $this->guard(fn () => $this->service->create($this->company(), $this->user($request), $data), 'lines');
        Toast::success("Created {$order->number}.");

        return to_route('sales.orders.show', $order);
    }

    public function show(Request $request, SalesOrder $order, SalesTrail $trail): Response
    {
        $company = $this->company();
        $order->load(['customer:id,name', 'lines.product.salesUnit:id,abbreviation', 'lines.product.baseUnit:id,abbreviation']);
        $form = $this->form->for($company);
        $names = collect($form['warehouses'])->pluck('name', 'id');
        $invoices = [];
        foreach (SalesInvoice::where('sales_order_id', $order->id)->orderBy('id')->get() as $i) {
            $invoices[] = ['id' => $i->id, 'number' => $i->number, 'date' => $i->invoice_date->toDateString(), 'status' => $i->status, 'total' => (string) $i->total];
        }

        return Inertia::render('sales/SalesOrder', [
            'order' => [
                'id' => $order->id, 'number' => $order->number, 'customer' => $order->customer?->name, 'customer_id' => $order->contact_id, 'date' => $order->order_date->toDateString(),
                'delivery_date' => $order->delivery_date?->toDateString(), 'status' => $order->status, 'warehouse_id' => $order->warehouse_id,
                'warehouse' => $order->warehouse_id ? ($names[$order->warehouse_id] ?? null) : null, 'address' => $order->delivery_address, 'notes' => $order->notes,
                'from_quote' => $order->quotation_id !== null, 'salesperson_id' => $order->salesperson_id,
                'subtotal' => (string) $order->subtotal, 'tax' => (string) $order->tax_total, 'total' => (string) $order->total,
                'lines' => SalesFormData::lines($order), 'invoices' => $invoices, 'trail' => $trail->forOrder($order),
            ],
            'warehouses' => $form['warehouses'], 'salespeople' => Salesperson::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'viaLogistics' => $this->deliveries->enabledFor($company),
            // A draft edits in place, so it needs the same pick-lists as a new order.
            ...($order->status === SalesOrder::DRAFT ? ['customers' => $form['customers'], 'products' => $form['products']] : []),
        ]);
    }

    public function update(Request $request, SalesOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'contact_id' => ['sometimes', 'integer'], 'order_date' => ['sometimes', 'date'],
            'salesperson_id' => ['nullable', 'integer', Rule::exists('salespeople', 'id')->where('company_id', $this->company()->id)->where('is_active', true)],
            'delivery_date' => ['nullable', 'date', 'after_or_equal:'.($request->input('order_date') ?: $order->order_date->toDateString())],
            'warehouse_id' => ['nullable', 'integer'], 'delivery_address' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['sometimes', 'array', 'min:1'], 'lines.*.product_id' => ['required', 'integer'], 'lines.*.unit_id' => ['nullable', 'integer'], 'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $this->guard(fn () => $this->service->update($order, $data), isset($data['lines']) ? 'lines' : 'status');
        Toast::success("{$order->number} saved.");

        return back();
    }

    public function approve(Request $request, SalesOrder $order): RedirectResponse
    {
        $this->guard(fn () => $this->service->approve($this->company(), $this->user($request), $order));
        Toast::success("Approved {$order->number}. The stock is set aside for it.");

        return back();
    }

    public function cancel(SalesOrder $order): RedirectResponse
    {
        $this->guard(fn () => $this->service->cancel($this->company(), $order));
        Toast::success("Cancelled {$order->number}.");

        return back();
    }

    public function send(Request $request, SalesOrder $order): RedirectResponse
    {
        $number = $this->guard(fn () => $this->service->sendToLogistics($this->company(), $this->user($request), $order));
        Toast::success("Sent to Logistics as {$number}.");

        return back();
    }

    public function deliver(Request $request, SalesOrder $order): RedirectResponse
    {
        $number = $this->guard(fn () => $this->service->deliverNow($this->company(), $this->user($request), $order));
        Toast::success("Delivered as {$number}. Stock has left the warehouse.");

        return back();
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
