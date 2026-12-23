<?php

namespace App\Modules\Logistics\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Contracts\WarehouseDirectory;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Logistics\Http\Concerns\ReportsLogisticsRuleBreaks;
use App\Modules\Logistics\Models\Delivery;
use App\Modules\Logistics\Models\DeliveryLine;
use App\Modules\Logistics\Models\Vehicle;
use App\Modules\Logistics\Services\DeliveryMath;
use App\Modules\Logistics\Services\DeliveryService;
use App\Modules\Products\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DeliveryController extends Controller
{
    use ReportsLogisticsRuleBreaks, ResolvesCompany;

    public function __construct(private DeliveryService $service) {}

    public function index(Request $request, WarehouseDirectory $directory): Response
    {
        $company = $this->company();
        $status = (string) $request->query('status', '');
        $deliveries = Delivery::with(['vehicle:id,plate', 'lines.product:id,sku,name,base_unit_id', 'lines.product.baseUnit:id,abbreviation'])
            ->when(in_array($status, [Delivery::DRAFT, Delivery::READY, Delivery::LOADING, Delivery::IN_TRANSIT, Delivery::DELIVERED, Delivery::FAILED, Delivery::CANCELLED], true), fn ($q) => $q->where('status', $status))
            ->orderByRaw("case status when 'in_transit' then 0 when 'loading' then 1 when 'ready' then 2 when 'draft' then 3 when 'failed' then 4 else 5 end")
            ->orderBy('scheduled_for')->orderBy('id')->paginate(20)->withQueryString();
        $warehouses = $directory->active($company);
        $names = collect($warehouses)->pluck('name', 'id');

        return Inertia::render('logistics/Deliveries', [
            'filters' => ['status' => $status],
            'deliveries' => $deliveries->through(fn (Delivery $d) => [
                'id' => $d->id, 'number' => $d->number, 'status' => $d->status, 'customer' => $d->customer_name, 'address' => $d->address, 'phone' => $d->phone, 'reference' => $d->reference,
                'warehouse' => $names[$d->warehouse_id] ?? null, 'vehicle_id' => $d->vehicle_id, 'vehicle' => $d->vehicle?->plate, 'driver' => $d->driver,
                'date' => $d->scheduled_for->toDateString(), 'time' => $d->scheduled_time, 'weight' => $d->weight_kg === null ? null : (string) $d->weight_kg,
                'notes' => $d->notes, 'failure_reason' => $d->failure_reason,
                'lines' => $d->lines->map(fn (DeliveryLine $l) => ['sku' => $l->product?->sku, 'name' => $l->product?->name, 'unit' => $l->product?->baseUnit?->abbreviation, 'quantity' => (string) $l->quantity]),
            ]),
            'warehouses' => $warehouses,
            'vehicles' => Vehicle::where('is_active', true)->orderBy('plate')->get(['id', 'plate', 'description', 'driver', 'status']),
        ]);
    }

    /** A new delivery opens as the same blank sheet a saved one shows. */
    public function create(WarehouseDirectory $directory): Response
    {
        $company = $this->company();

        return Inertia::render('logistics/Delivery', [
            'delivery' => null, 'vehicles' => [],
            'warehouses' => $directory->active($company),
            'products' => Product::where(['is_stocked' => true, 'is_active' => true])->orderBy('sku')->get(['id', 'sku', 'name']),
            'today' => now($company->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:160'], 'address' => ['required', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'],
            'reference' => ['nullable', 'string', 'max:60'], 'warehouse_id' => ['required', 'integer'], 'scheduled_for' => ['required', 'date'],
            'scheduled_time' => ['nullable', 'date_format:H:i'], 'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:999999999'], 'notes' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:1'], 'lines.*.product_id' => ['required', 'integer'], 'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
        ]);
        $company = $this->company();
        $directory = app(WarehouseDirectory::class);
        if (! collect($directory->active($company))->contains('id', (int) $data['warehouse_id'])) {
            abort(422, 'Choose a warehouse.');
        }
        $lines = [];
        foreach ($data['lines'] as $line) {
            $lines[] = ['product_id' => (int) $line['product_id'], 'quantity' => $this->service->quantity($line['quantity'])];
        }
        $delivery = $this->guard(fn () => $this->service->create($company, $this->user($request), [
            'customer_name' => $data['customer_name'], 'address' => $data['address'], 'phone' => $data['phone'] ?? null, 'reference' => $data['reference'] ?? null,
            'warehouse_id' => (int) $data['warehouse_id'], 'scheduled_for' => $data['scheduled_for'], 'scheduled_time' => $data['scheduled_time'] ?? null,
            'weight_kg' => isset($data['weight_kg']) ? DeliveryMath::decimal($data['weight_kg'], 2) : null, 'notes' => $data['notes'] ?? null,
        ], $lines));
        Toast::success("Created {$delivery->number}.");

        return to_route('logistics.deliveries.show', $delivery);
    }

    public function show(Delivery $delivery, WarehouseDirectory $directory): Response
    {
        $company = $this->company();
        $delivery->load(['vehicle:id,plate', 'lines.product:id,sku,name,base_unit_id', 'lines.product.baseUnit:id,abbreviation']);
        $lines = [];
        foreach ($delivery->lines as $l) {
            $lines[] = ['sku' => $l->product?->sku, 'name' => $l->product?->name, 'unit' => $l->product?->baseUnit?->abbreviation, 'quantity' => (string) $l->quantity];
        }
        $names = collect($directory->active($company))->pluck('name', 'id');

        return Inertia::render('logistics/Delivery', [
            'delivery' => [
                'id' => $delivery->id, 'number' => $delivery->number, 'status' => $delivery->status, 'customer' => $delivery->customer_name, 'address' => $delivery->address, 'phone' => $delivery->phone,
                'reference' => $delivery->reference, 'warehouse' => $names[$delivery->warehouse_id] ?? null, 'vehicle_id' => $delivery->vehicle_id, 'vehicle' => $delivery->vehicle?->plate, 'driver' => $delivery->driver,
                'date' => $delivery->scheduled_for->toDateString(), 'time' => $delivery->scheduled_time, 'weight' => $delivery->weight_kg === null ? null : (string) $delivery->weight_kg,
                'notes' => $delivery->notes, 'failure_reason' => $delivery->failure_reason, 'lines' => $lines,
            ],
            'vehicles' => Vehicle::where('is_active', true)->orderBy('plate')->get(['id', 'plate', 'description', 'driver', 'status']),
        ]);
    }

    public function ready(Delivery $delivery): RedirectResponse
    {
        $this->guard(fn () => $this->service->markReady($this->company(), $delivery), 'delivery');
        Toast::success("{$delivery->number} is ready. The stock is set aside for it.");

        return back();
    }

    public function schedule(Request $request, Delivery $delivery): RedirectResponse
    {
        $data = $request->validate(['vehicle_id' => ['nullable', 'integer'], 'driver' => ['nullable', 'string', 'max:120'], 'date' => ['required', 'date'], 'time' => ['nullable', 'date_format:H:i']]);
        $vehicle = ($data['vehicle_id'] ?? null) ? Vehicle::find((int) $data['vehicle_id']) ?? abort(404) : null;
        $this->guard(fn () => $this->service->schedule($delivery, $vehicle, $data['driver'] ?? null, $data['date'], $data['time'] ?? null), 'delivery');
        Toast::success("Scheduled {$delivery->number}.");

        return back();
    }

    public function load(Delivery $delivery): RedirectResponse
    {
        $this->guard(fn () => $this->service->startLoading($delivery), 'delivery');
        Toast::success("Loading {$delivery->number}.");

        return back();
    }

    public function dispatch(Delivery $delivery): RedirectResponse
    {
        $this->guard(fn () => $this->service->dispatch($delivery), 'delivery');
        Toast::success("{$delivery->number} is on the road.");

        return back();
    }

    public function complete(Request $request, Delivery $delivery): RedirectResponse
    {
        $this->guard(fn () => $this->service->complete($this->company(), $this->user($request), $delivery), 'delivery');
        Toast::success("{$delivery->number} delivered. Stock has left the warehouse.");

        return back();
    }

    public function fail(Request $request, Delivery $delivery): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->guard(fn () => $this->service->fail($delivery, $data['reason']), 'delivery');
        Toast::success("{$delivery->number} marked as failed. The stock is free again.");

        return back();
    }

    public function cancel(Delivery $delivery): RedirectResponse
    {
        $this->guard(fn () => $this->service->cancel($delivery), 'delivery');
        Toast::success("Cancelled {$delivery->number}.");

        return back();
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
