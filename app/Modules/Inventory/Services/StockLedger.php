<?php

namespace App\Modules\Inventory\Services;

use App\Models\User;
use App\Modules\Foundation\Events\StockMovementRecorded;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\DocumentNumberGenerator;
use App\Modules\Foundation\Services\PeriodGuard;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Products\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Every change to stock goes through here and becomes a row in the stock ledger.
 * Costing is weighted average per product and warehouse. Stock never goes negative.
 *
 * Receipts and issues are called by Purchasing and Sales when those modules exist; opening balances,
 * adjustments and transfers are entered from Inventory's own pages.
 */
class StockLedger
{
    public function __construct(private PeriodGuard $periods, private DocumentNumberGenerator $numbers, private BinService $bins) {}

    /**
     * @param  numeric-string  $quantity  base units, greater than zero
     * @param  numeric-string  $unitCost
     */
    public function opening(Company $company, Product $product, Warehouse $warehouse, string $quantity, string $unitCost, CarbonImmutable $date, ?User $user = null, ?string $key = null): StockMovement
    {
        return $this->write($company, $product, $warehouse, $date, 'opening', $this->positive($quantity), $unitCost, 'Opening balance', $user, key: $key);
    }

    /**
     * @param  numeric-string  $quantity
     * @param  numeric-string  $unitCost
     */
    public function receive(Company $company, Product $product, Warehouse $warehouse, string $quantity, string $unitCost, CarbonImmutable $date, string $reference, ?User $user = null, ?string $key = null): StockMovement
    {
        return $this->write($company, $product, $warehouse, $date, 'receipt', $this->positive($quantity), $unitCost, $reference, $user, key: $key);
    }

    /** @param  numeric-string  $quantity */
    public function issue(Company $company, Product $product, Warehouse $warehouse, string $quantity, CarbonImmutable $date, string $reference, ?User $user = null, ?string $key = null): StockMovement
    {
        return $this->write($company, $product, $warehouse, $date, 'issue', bcmul($this->positive($quantity), '-1', 4), null, $reference, $user, key: $key);
    }

    /**
     * Goods sent back to a vendor, valued at average cost like any other removal.
     *
     * @param  numeric-string  $quantity
     */
    public function returnToVendor(Company $company, Product $product, Warehouse $warehouse, string $quantity, CarbonImmutable $date, string $reference, ?User $user = null, ?string $key = null): StockMovement
    {
        return $this->write($company, $product, $warehouse, $date, 'vendor_return', bcmul($this->positive($quantity), '-1', 4), null, $reference, $user, key: $key);
    }

    /**
     * Goods handed to a customer on a delivery, valued at average cost like any other removal.
     *
     * @param  numeric-string  $quantity
     */
    public function deliver(Company $company, Product $product, Warehouse $warehouse, string $quantity, CarbonImmutable $date, string $reference, ?User $user = null, ?string $key = null): StockMovement
    {
        return $this->write($company, $product, $warehouse, $date, 'delivery', bcmul($this->positive($quantity), '-1', 4), null, $reference, $user, key: $key);
    }

    /**
     * Moves stock between warehouses at cost: the receiving side gets exactly the value the sending side lost.
     *
     * @param  numeric-string  $quantity
     * @return array{out: StockMovement, in: StockMovement}
     */
    public function transfer(Company $company, Product $product, Warehouse $from, Warehouse $to, string $quantity, CarbonImmutable $date, ?User $user = null, ?string $note = null): array
    {
        if ($from->id === $to->id) {
            throw new StockException('Choose two different warehouses.');
        }
        $quantity = $this->positive($quantity);

        return DB::transaction(function () use ($company, $product, $from, $to, $quantity, $date, $user, $note) {
            $reference = $this->numbers->next($company, 'TR', $date);
            $group = (string) Str::uuid();
            $out = $this->write($company, $product, $from, $date, 'transfer_out', bcmul($quantity, '-1', 4), null, $reference, $user, transferGroup: $group, note: $note);
            $in = $this->write($company, $product, $to, $date, 'transfer_in', $quantity, null, $reference, $user, transferGroup: $group, note: $note, explicitValue: ltrim($out->value, '-'));

            return ['out' => $out, 'in' => $in];
        });
    }

    /**
     * Corrects stock with a reason. Positive adds, negative removes; removals are valued at average cost.
     *
     * @param  numeric-string  $quantity  signed, not zero
     * @param  numeric-string|null  $unitCost  needed only to add stock to an item that has none on hand
     */
    public function adjust(Company $company, Product $product, Warehouse $warehouse, string $quantity, string $reason, CarbonImmutable $date, ?User $user = null, ?string $unitCost = null, ?string $note = null): StockMovement
    {
        if (! in_array($reason, StockMovement::REASONS, true)) {
            throw new StockException('Choose a reason for the adjustment.');
        }
        if (bccomp($quantity, '0', 4) === 0) {
            throw new StockException('An adjustment cannot be zero.');
        }

        return DB::transaction(fn () => $this->write(
            $company, $product, $warehouse, $date, 'adjustment', bcadd($quantity, '0', 4), $unitCost,
            $this->numbers->next($company, 'ADJ', $date), $user, reason: $reason, note: $note,
        ));
    }

    /**
     * @param  numeric-string  $quantity  signed
     * @param  numeric-string|null  $unitCost  for stock coming in; outgoing stock always uses the running average
     * @param  numeric-string|null  $explicitValue  exact value for a transfer's receiving leg
     */
    private function write(
        Company $company, Product $product, Warehouse $warehouse, CarbonImmutable $date, string $type, string $quantity,
        ?string $unitCost, string $reference, ?User $user, ?string $reason = null, ?string $transferGroup = null,
        ?string $note = null, ?string $key = null, ?string $explicitValue = null,
    ): StockMovement {
        if ($key !== null) {
            $existing = StockMovement::withoutGlobalScopes()->where(['company_id' => $company->id, 'idempotency_key' => $key])->first();
            if ($existing) {
                return $existing;
            }
        }
        $this->assertAllowed($company, $product, $warehouse);
        $this->periods->assertPostable($company, $date, $user);

        return DB::transaction(function () use ($company, $product, $warehouse, $date, $type, $quantity, $unitCost, $reference, $user, $reason, $transferGroup, $note, $key, $explicitValue) {
            $balance = StockBalance::withoutGlobalScopes()->lockForUpdate()->firstOrCreate(
                ['company_id' => $company->id, 'product_id' => $product->id, 'warehouse_id' => $warehouse->id],
                ['quantity' => '0', 'value' => '0'],
            );
            $onHand = (string) $balance->quantity;
            $stockValue = (string) $balance->value;
            $inbound = bccomp($quantity, '0', 4) > 0;

            if ($inbound) {
                $average = bccomp($onHand, '0', 4) > 0 ? bcdiv($stockValue, $onHand, 4) : '0.0000';
                $cost = $unitCost ?? ($explicitValue !== null ? bcdiv($explicitValue, $quantity, 4) : $average);
                if (bccomp($cost, '0', 4) <= 0 && $explicitValue === null) {
                    throw new StockException('Enter the unit cost for stock coming in.');
                }
                $value = $explicitValue ?? $this->round(bcmul($quantity, $cost, 6));
            } else {
                $out = ltrim($quantity, '-');
                if (bccomp($onHand, $out, 4) < 0) {
                    throw new StockException("Not enough stock of {$product->sku}: {$onHand} on hand, {$out} needed.");
                }
                // Taking out everything takes out the whole value, so rounding never leaves a residue.
                $outValue = bccomp($onHand, $out, 4) === 0 ? $stockValue : $this->round(bcmul($out, bcdiv($stockValue, $onHand, 6), 6));
                $cost = bcdiv($outValue, $out, 4);
                $value = bcmul($outValue, '-1', 2);
            }

            $newQuantity = bcadd($onHand, $quantity, 4);
            $newValue = bcadd($stockValue, $value, 2);
            $balance->forceFill(['quantity' => $newQuantity, 'value' => $newValue])->save();
            if (! $inbound) {
                $this->bins->trim($company, $product, $warehouse);
            }

            $movement = StockMovement::create([
                'company_id' => $company->id, 'product_id' => $product->id, 'warehouse_id' => $warehouse->id,
                'movement_date' => $date->toDateString(), 'type' => $type, 'reason' => $reason,
                'quantity' => $quantity, 'unit_cost' => $cost, 'value' => $value,
                'balance_quantity' => $newQuantity, 'balance_value' => $newValue,
                'reference' => $reference, 'transfer_group' => $transferGroup, 'idempotency_key' => $key,
                'note' => $note, 'created_by' => $user?->id,
            ]);

            event(new StockMovementRecorded(
                $company->id, $movement->id, str_starts_with($type, 'transfer') ? 'transfer' : $type,
                $value, $date, $reference, $user?->id,
            ));

            return $movement;
        });
    }

    private function assertAllowed(Company $company, Product $product, Warehouse $warehouse): void
    {
        if ($product->company_id !== $company->id || $warehouse->company_id !== $company->id) {
            throw new StockException('The product and warehouse must belong to the same company.');
        }
        if (! $product->is_stocked) {
            throw new StockException("{$product->sku} is not a stocked item (services and non-stocked items have no stock).");
        }
        if (! $product->is_active || ! $warehouse->is_active) {
            throw new StockException('The product and the warehouse must both be active.');
        }
    }

    /**
     * @param  numeric-string  $quantity
     * @return numeric-string
     */
    private function positive(string $quantity): string
    {
        if (bccomp($quantity, '0', 4) <= 0) {
            throw new StockException('The quantity must be greater than zero.');
        }

        return bcadd($quantity, '0', 4);
    }

    /**
     * Half-up rounding to centavos of a 6-decimal product.
     *
     * @param  numeric-string  $n
     * @return numeric-string
     */
    private function round(string $n): string
    {
        $adjust = bccomp($n, '0', 6) >= 0 ? '0.005' : '-0.005';

        return bcadd(bcadd($n, $adjust, 6), '0', 2);
    }
}
