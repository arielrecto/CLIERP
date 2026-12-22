<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Contracts\DeliveryRequests;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Sales\Http\Concerns\ReportsSalesRuleBreaks;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\Salesperson;
use App\Modules\Sales\Services\OrderService;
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
            ...$form, 'salespeople' => Salesperson::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'viaLogistics' => $this->deliveries->enabledFor($company), 'today' => now($company->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'contact_id' => ['required', 'integer'], 'salesperson_id' => ['nullable', 'integer', Rule::exists('salespeople', 'id')->where('company_id', $this->company()->id)->where('is_active', true)], 'order_date' => ['required', 'date'], 'delivery_date' => ['nullable', 'date', 'after_or_equal:order_date'], 'warehouse_id' => ['nullable', 'integer'],
            'delivery_address' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'], 'lines.*.product_id' => ['required', 'integer'], 'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $order = $this->guard(fn () => $this->service->create($this->company(), $this->user($request), $data), 'lines');
        Toast::success("Created {$order->number}.");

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
