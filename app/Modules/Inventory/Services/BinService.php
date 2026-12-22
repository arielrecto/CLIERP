<?php

namespace App\Modules\Inventory\Services;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Inventory\Models\BinLocation;
use App\Modules\Inventory\Models\BinStock;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Models\WarehouseZone;
use App\Modules\Products\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Where things sit inside a warehouse: zone > aisle > section > level > bin.
 * The warehouse total still comes from the stock ledger. Bins only say where that stock is, so what is
 * on hand but in no bin is "awaiting put-away" at the receiving dock.
 */
class BinService
{
    public const MAX_NEW_BINS = 2000;

    public function __construct(private ActivityLogger $log) {}

    public function createZone(Company $company, Warehouse $warehouse, string $code, string $name, ?string $purpose): WarehouseZone
    {
        $this->own($company, $warehouse);
        $code = strtoupper(trim($code));
        if ($code === '' || WarehouseZone::withoutGlobalScopes()->where(['warehouse_id' => $warehouse->id, 'code' => $code])->exists()) {
            throw new StockException('That zone code is empty or already used in this warehouse.');
        }

        return WarehouseZone::create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id, 'code' => $code, 'name' => trim($name), 'purpose' => $purpose]);
    }

    /**
     * Builds a block of bins: each aisle gets sections × levels × bins positions. Existing codes are skipped.
     *
     * @param  list<string>  $aisles
     * @return int bins created
     */
    public function generate(Company $company, User $user, Warehouse $warehouse, ?WarehouseZone $zone, array $aisles, int $sections, int $levels, int $bins): int
    {
        $this->own($company, $warehouse);
        if ($zone && $zone->warehouse_id !== $warehouse->id) {
            throw new StockException('That zone belongs to another warehouse.');
        }
        $aisles = array_values(array_unique(array_filter(array_map(fn ($a) => strtoupper(trim($a)), $aisles), fn ($a) => $a !== '' && preg_match('/^[A-Z0-9]{1,6}$/', $a) === 1)));
        if ($aisles === []) {
            throw new StockException('Name at least one aisle, for example A.');
        }
        if (min($sections, $levels, $bins) < 1 || count($aisles) * $sections * $levels * $bins > self::MAX_NEW_BINS) {
            throw new StockException('Sections, levels and bins must each be at least 1, and no more than '.self::MAX_NEW_BINS.' bins can be made at once.');
        }

        return DB::transaction(function () use ($company, $user, $warehouse, $zone, $aisles, $sections, $levels, $bins) {
            $existing = BinLocation::withoutGlobalScopes()->where('warehouse_id', $warehouse->id)->pluck('code')->flip();
            $made = 0;
            foreach ($aisles as $aisle) {
                for ($s = 1; $s <= $sections; $s++) {
                    for ($l = 1; $l <= $levels; $l++) {
                        for ($b = 1; $b <= $bins; $b++) {
                            [$sec, $lev, $bin] = [sprintf('%02d', $s), sprintf('%02d', $l), sprintf('%02d', $b)];
                            $code = "{$aisle}-{$sec}-{$lev}-{$bin}";
                            if ($existing->has($code)) {
                                continue;
                            }
                            BinLocation::create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id, 'warehouse_zone_id' => $zone?->id, 'aisle' => $aisle, 'section' => $sec, 'level' => $lev, 'bin' => $bin, 'code' => $code, 'is_active' => true]);
                            $made++;
                        }
                    }
                }
            }
            $this->log->log('bins.generated', "Made {$made} bins in {$warehouse->name}", $warehouse, company: $company, userId: $user->id);

            return $made;
        });
    }

    /**
     * Items on hand in a warehouse that are not yet in a bin, with how much is waiting.
     *
     * @return list<array{product_id: int, sku: string|null, name: string|null, unit: string|null, quantity: numeric-string}>
     */
    public function awaitingPutAway(Company $company, Warehouse $warehouse): array
    {
        $inBins = BinStock::withoutGlobalScopes()->where(['company_id' => $company->id, 'warehouse_id' => $warehouse->id])
            ->toBase()->selectRaw('product_id, sum(quantity) as q')->groupBy('product_id')->pluck('q', 'product_id');
        $rows = [];
        foreach (StockBalance::withoutGlobalScopes()->with('product:id,sku,name,base_unit_id', 'product.baseUnit:id,abbreviation')->where(['company_id' => $company->id, 'warehouse_id' => $warehouse->id])->where('quantity', '>', 0)->get() as $b) {
            $waiting = bcsub($this->num($b->quantity), $this->num($inBins[$b->product_id] ?? 0), 4);
            if (bccomp($waiting, '0', 4) > 0) {
                $rows[] = ['product_id' => $b->product_id, 'sku' => $b->product?->sku, 'name' => $b->product?->name, 'unit' => $b->product?->baseUnit?->abbreviation, 'quantity' => $waiting];
            }
        }

        return $rows;
    }

    /**
     * A user-entered quantity as an exact decimal, greater than zero.
     *
     * @return numeric-string
     */
    public function quantity(mixed $value): string
    {
        return $this->positive($this->num($value));
    }

    /**
     * What is on hand in the warehouse but not yet in any bin.
     *
     * @return numeric-string
     */
    public function unassigned(Company $company, Product $product, Warehouse $warehouse): string
    {
        $onHand = StockBalance::withoutGlobalScopes()->where(['company_id' => $company->id, 'product_id' => $product->id, 'warehouse_id' => $warehouse->id])->value('quantity');
        $inBins = BinStock::withoutGlobalScopes()->where(['company_id' => $company->id, 'product_id' => $product->id, 'warehouse_id' => $warehouse->id])->sum('quantity');

        return bcsub($this->num($onHand), $this->num($inBins), 4);
    }

    /** @param  numeric-string  $quantity */
    public function putAway(Company $company, User $user, Product $product, BinLocation $bin, string $quantity): void
    {
        $quantity = $this->positive($quantity);
        $this->ownBin($company, $bin);
        if (! $bin->is_active) {
            throw new StockException("Bin {$bin->code} is not in use.");
        }
        $warehouse = Warehouse::withoutGlobalScopes()->findOrFail($bin->warehouse_id);
        DB::transaction(function () use ($company, $user, $product, $bin, $quantity, $warehouse) {
            $free = $this->unassigned($company, $product, $warehouse);
            if (bccomp($quantity, $free, 4) > 0) {
                throw new StockException("Only {$free} of {$product->sku} is waiting to be put away in {$warehouse->name}.");
            }
            $this->add($company, $bin, $product, $quantity);
            $this->log->log('bin.put_away', "Put away {$quantity} × {$product->sku} in {$bin->code}", $bin, company: $company, userId: $user->id);
        });
    }

    /** @param  numeric-string  $quantity */
    public function move(Company $company, User $user, Product $product, BinLocation $from, BinLocation $to, string $quantity): void
    {
        $quantity = $this->positive($quantity);
        $this->ownBin($company, $from);
        $this->ownBin($company, $to);
        if ($from->warehouse_id !== $to->warehouse_id) {
            throw new StockException('Use a stock transfer to move goods between warehouses.');
        }
        if ($from->id === $to->id || ! $to->is_active) {
            throw new StockException('Choose a different bin that is in use.');
        }
        DB::transaction(function () use ($company, $user, $product, $from, $to, $quantity) {
            $row = BinStock::withoutGlobalScopes()->lockForUpdate()->where(['bin_location_id' => $from->id, 'product_id' => $product->id])->first();
            $have = $row ? $this->num($row->quantity) : '0.0000';
            if (bccomp($quantity, $have, 4) > 0) {
                throw new StockException("Bin {$from->code} holds only {$have} of {$product->sku}.");
            }
            $this->take($row, $quantity);
            $this->add($company, $to, $product, $quantity);
            $this->log->log('bin.moved', "Moved {$quantity} × {$product->sku} from {$from->code} to {$to->code}", $from, company: $company, userId: $user->id);
        });
    }

    public function retire(Company $company, User $user, BinLocation $bin): void
    {
        $this->ownBin($company, $bin);
        if (BinStock::withoutGlobalScopes()->where('bin_location_id', $bin->id)->where('quantity', '>', 0)->exists()) {
            throw new StockException("Bin {$bin->code} still holds stock. Move it first.");
        }
        $bin->update(['is_active' => ! $bin->is_active]);
        $this->log->log('bin.updated', ($bin->is_active ? 'Reopened ' : 'Retired ')."bin {$bin->code}", $bin, company: $company, userId: $user->id);
    }

    /**
     * After stock leaves the warehouse, the bins cannot hold more than is left. The excess comes out of the
     * bins in code order, as a picker would work down the aisles.
     */
    public function trim(Company $company, Product $product, Warehouse $warehouse): void
    {
        $over = $this->unassigned($company, $product, $warehouse);
        if (bccomp($over, '0', 4) >= 0) {
            return;
        }
        $excess = bcmul($over, '-1', 4);
        $rows = BinStock::withoutGlobalScopes()->where(['bin_stocks.company_id' => $company->id, 'bin_stocks.product_id' => $product->id, 'bin_stocks.warehouse_id' => $warehouse->id])
            ->join('bin_locations', 'bin_locations.id', '=', 'bin_stocks.bin_location_id')->orderBy('bin_locations.code')->select('bin_stocks.*')->lockForUpdate()->get();
        foreach ($rows as $row) {
            if (bccomp($excess, '0', 4) <= 0) {
                break;
            }
            $take = bccomp($this->num($row->quantity), $excess, 4) < 0 ? $this->num($row->quantity) : $excess;
            $this->take($row, $take);
            $excess = bcsub($excess, $take, 4);
        }
    }

    /** @param  numeric-string  $quantity */
    private function add(Company $company, BinLocation $bin, Product $product, string $quantity): void
    {
        $row = BinStock::withoutGlobalScopes()->firstOrCreate(
            ['bin_location_id' => $bin->id, 'product_id' => $product->id],
            ['company_id' => $company->id, 'warehouse_id' => $bin->warehouse_id, 'quantity' => '0'],
        );
        $row->update(['quantity' => bcadd($this->num($row->quantity), $quantity, 4)]);
    }

    /** @param  numeric-string  $quantity */
    private function take(?BinStock $row, string $quantity): void
    {
        if (! $row) {
            return;
        }
        $left = bcsub($this->num($row->quantity), $quantity, 4);
        bccomp($left, '0', 4) <= 0 ? $row->delete() : $row->update(['quantity' => $left]);
    }

    private function own(Company $company, Warehouse $warehouse): void
    {
        if ($warehouse->company_id !== $company->id) {
            throw new StockException('That warehouse is not in this company.');
        }
    }

    private function ownBin(Company $company, BinLocation $bin): void
    {
        if ($bin->company_id !== $company->id) {
            throw new StockException('That bin is not in this company.');
        }
    }

    /**
     * @param  numeric-string  $q
     * @return numeric-string
     */
    private function positive(string $q): string
    {
        if (bccomp($q, '0', 4) <= 0) {
            throw new StockException('The quantity must be greater than zero.');
        }

        return bcadd($q, '0', 4);
    }

    /** @return numeric-string */
    private function num(mixed $v): string
    {
        $s = is_scalar($v) ? (string) $v : '0';

        return is_numeric($s) ? bcadd($s, '0', 4) : '0.0000';
    }
}
