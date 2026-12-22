<?php

namespace App\Modules\Logistics\Services;

use App\Models\User;
use App\Modules\Foundation\Contracts\StockAvailability;
use App\Modules\Foundation\Events\GoodsDelivered;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Logistics\Models\Delivery;
use App\Modules\Logistics\Models\Vehicle;
use App\Modules\Products\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The life of a delivery: draft → ready (stock is reserved) → loading → in transit → delivered or failed.
 * Stock leaves the warehouse only when the customer has the goods; until then it is reserved, not gone.
 */
class DeliveryService
{
    public function __construct(private DocumentNumberGenerator $numbers, private StockAvailability $stock) {}

    /** @return numeric-string */
    public function quantity(mixed $value): string
    {
        $s = is_scalar($value) ? (string) $value : '0';
        $n = is_numeric($s) ? bcadd($s, '0', 4) : '0.0000';
        if (bccomp($n, '0', 4) <= 0) {
            throw new LogisticsException('Enter a quantity greater than zero.');
        }

        return $n;
    }

    /**
     * @param  array{customer_name: string, address: string, phone?: string|null, reference?: string|null, warehouse_id: int, scheduled_for: string, scheduled_time?: string|null, weight_kg?: numeric-string|null, notes?: string|null, source_type?: string|null, source_id?: int|null}  $data
     * @param  list<array{product_id: int, quantity: numeric-string}>  $lines
     */
    public function create(Company $company, User $user, array $data, array $lines): Delivery
    {
        $merged = [];
        foreach ($lines as $line) {
            $merged[$line['product_id']] = bcadd($merged[$line['product_id']] ?? '0', $line['quantity'], 4);
        }
        if ($merged === []) {
            throw new LogisticsException('Add at least one item to deliver.');
        }
        foreach (array_keys($merged) as $productId) {
            $product = Product::withoutGlobalScopes()->where('company_id', $company->id)->find($productId);
            if (! $product || ! $product->is_stocked) {
                throw new LogisticsException('Only stocked products can be delivered.');
            }
        }

        return DB::transaction(function () use ($company, $user, $data, $merged) {
            $date = CarbonImmutable::parse($data['scheduled_for'], $company->timezone);
            $delivery = Delivery::withoutGlobalScopes()->create([
                ...$data, 'company_id' => $company->id, 'number' => $this->numbers->next($company, 'DR', $date),
                'status' => Delivery::DRAFT, 'created_by' => $user->id,
            ]);
            foreach ($merged as $productId => $quantity) {
                $delivery->lines()->create(['product_id' => $productId, 'quantity' => $quantity]);
            }

            return $delivery;
        });
    }

    /** Checks that every line can be covered by stock nobody else has claimed, then claims it. */
    public function markReady(Company $company, Delivery $delivery): void
    {
        $this->expect($delivery, [Delivery::DRAFT], 'Only a draft can be made ready.');
        if ($delivery->source_type === Delivery::FROM_SALES_ORDER) {
            $delivery->update(['status' => Delivery::READY]); // the order reserved this stock when it was approved

            return;
        }
        foreach ($delivery->lines()->with('product:id,sku,name')->get() as $line) {
            $available = $this->stock->available($company, $line->product_id, $delivery->warehouse_id);
            $needed = DeliveryMath::decimal($line->quantity);
            if (bccomp($available, $needed, 4) < 0) {
                throw new LogisticsException("{$line->product->name}: only ".rtrim(rtrim($available, '0'), '.').' available to promise, but the delivery needs '.rtrim(rtrim($needed, '0'), '.').'.');
            }
        }
        $delivery->update(['status' => Delivery::READY]);
    }

    public function schedule(Delivery $delivery, ?Vehicle $vehicle, ?string $driver, string $date, ?string $time): void
    {
        $this->expect($delivery, [Delivery::DRAFT, Delivery::READY, Delivery::LOADING, Delivery::FAILED], 'This delivery can no longer be rescheduled.');
        if ($vehicle && ($vehicle->status === Vehicle::MAINTENANCE || ! $vehicle->is_active)) {
            throw new LogisticsException("{$vehicle->plate} is in maintenance. Choose another vehicle.");
        }
        $delivery->update([
            'vehicle_id' => $vehicle?->id, 'driver' => $driver ?: $vehicle?->driver, 'scheduled_for' => $date, 'scheduled_time' => $time,
            'status' => $delivery->status === Delivery::FAILED ? Delivery::DRAFT : $delivery->status, 'failure_reason' => null,
        ]);
    }

    public function startLoading(Delivery $delivery): void
    {
        $this->expect($delivery, [Delivery::READY], 'Only a delivery that is ready can start loading.');
        $this->needVehicle($delivery);
        $delivery->update(['status' => Delivery::LOADING]);
    }

    public function dispatch(Delivery $delivery): void
    {
        $this->expect($delivery, [Delivery::LOADING], 'Load the vehicle before sending it out.');
        $vehicle = $this->needVehicle($delivery);
        $delivery->update(['status' => Delivery::IN_TRANSIT]);
        $vehicle->update(['status' => Vehicle::ON_TRIP]);
    }

    /** The customer has the goods: stock leaves the warehouse at average cost. */
    public function complete(Company $company, User $user, Delivery $delivery): void
    {
        $this->expect($delivery, [Delivery::IN_TRANSIT], 'Only a delivery that is on the road can be completed.');
        DB::transaction(function () use ($company, $user, $delivery) {
            $date = CarbonImmutable::now($company->timezone);
            $delivery->update(['status' => Delivery::DELIVERED, 'delivered_at' => $date]);
            foreach ($delivery->lines()->get() as $line) {
                event(new GoodsDelivered($company->id, $line->product_id, $delivery->warehouse_id, DeliveryMath::decimal($line->quantity), $date, $delivery->number, "delivery_line:{$line->id}", $user->id, $delivery->source_type, $delivery->source_id));
            }
            $this->release($delivery);
        });
    }

    /** The goods did not reach the customer. They stay in the warehouse and the reservation is let go. */
    public function fail(Delivery $delivery, string $reason): void
    {
        $this->expect($delivery, [Delivery::LOADING, Delivery::IN_TRANSIT], 'Only a delivery that is loading or on the road can fail.');
        DB::transaction(function () use ($delivery, $reason) {
            $delivery->update(['status' => Delivery::FAILED, 'failure_reason' => $reason]);
            $this->release($delivery);
        });
    }

    public function cancel(Delivery $delivery): void
    {
        $this->expect($delivery, [Delivery::DRAFT, Delivery::READY, Delivery::FAILED], 'This delivery can no longer be cancelled.');
        $delivery->update(['status' => Delivery::CANCELLED]);
    }

    /** Frees the vehicle when it has no other delivery on the road. */
    private function release(Delivery $delivery): void
    {
        $vehicle = $delivery->vehicle;
        if ($vehicle && $vehicle->status === Vehicle::ON_TRIP
            && ! Delivery::withoutGlobalScopes()->where(['vehicle_id' => $vehicle->id, 'status' => Delivery::IN_TRANSIT])->where('id', '!=', $delivery->id)->exists()) {
            $vehicle->update(['status' => Vehicle::AVAILABLE]);
        }
    }

    private function needVehicle(Delivery $delivery): Vehicle
    {
        $vehicle = $delivery->vehicle;
        if (! $vehicle) {
            throw new LogisticsException('Assign a vehicle first.');
        }
        if ($vehicle->status === Vehicle::MAINTENANCE) {
            throw new LogisticsException("{$vehicle->plate} is in maintenance. Choose another vehicle.");
        }

        return $vehicle;
    }

    /** @param  list<string>  $statuses */
    private function expect(Delivery $delivery, array $statuses, string $message): void
    {
        if (! in_array($delivery->status, $statuses, true)) {
            throw new LogisticsException($message);
        }
    }
}
