<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;

/** Compares what is on hand with each item's reorder point, using real usage over the last 30 days for days of cover. */
class ReplenishmentReport
{
    public const WINDOW_DAYS = 30;

    /**
     * @return list<array{id: int, product_id: int, sku: string, name: string, unit: string|null, warehouse_id: int, warehouse: string, on_hand: numeric-string, min: numeric-string, max: numeric-string, daily_use: numeric-string, cover_days: int|null, status: string, suggested: numeric-string}>
     */
    public function rows(Company $company, ?int $warehouseId = null): array
    {
        $levels = StockLevel::withoutGlobalScopes()->where('company_id', $company->id)
            ->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->with(['product:id,sku,name,base_unit_id', 'product.baseUnit:id,abbreviation'])->get();
        $warehouses = Warehouse::withoutGlobalScopes()->where('company_id', $company->id)->pluck('code', 'id');
        $onHand = StockBalance::withoutGlobalScopes()->where('company_id', $company->id)->get()->keyBy(fn ($b) => "{$b->product_id}|{$b->warehouse_id}");
        $since = now($company->timezone)->subDays(self::WINDOW_DAYS)->toDateString();
        $usage = StockMovement::withoutGlobalScopes()->where(['company_id' => $company->id, 'type' => 'issue'])->whereDate('movement_date', '>=', $since)
            ->toBase()->selectRaw('product_id, warehouse_id, sum(quantity) as q')->groupBy('product_id', 'warehouse_id')->get()
            ->keyBy(fn ($r) => "{$r->product_id}|{$r->warehouse_id}");

        $rows = [];
        foreach ($levels as $lv) {
            $key = "{$lv->product_id}|{$lv->warehouse_id}";
            $have = (string) ($onHand->get($key)->quantity ?? '0.0000');
            $used = ltrim((string) ($usage->get($key)->q ?? '0'), '-');
            $daily = bcdiv(is_numeric($used) ? bcadd($used, '0', 4) : '0.0000', (string) self::WINDOW_DAYS, 4);
            $order = bccomp($have, (string) $lv->min_level, 4) <= 0;
            $watch = ! $order && bccomp($have, bcmul((string) $lv->min_level, '1.3', 4), 4) <= 0;
            $short = bcsub((string) $lv->max_level, $have, 4);
            $rows[] = [
                'id' => $lv->id, 'product_id' => $lv->product_id, 'sku' => (string) $lv->product?->sku, 'name' => (string) $lv->product?->name,
                'unit' => $lv->product?->baseUnit?->abbreviation, 'warehouse_id' => $lv->warehouse_id, 'warehouse' => (string) ($warehouses[$lv->warehouse_id] ?? ''),
                'on_hand' => $have, 'min' => (string) $lv->min_level, 'max' => (string) $lv->max_level, 'daily_use' => $daily,
                'cover_days' => bccomp($daily, '0', 4) > 0 ? (int) bcdiv($have, $daily, 0) : null,
                'status' => $order ? 'order_now' : ($watch ? 'watch' : 'healthy'),
                'suggested' => $order && bccomp($short, '0', 4) > 0 ? $this->ceil($short) : '0.0000',
            ];
        }
        usort($rows, fn ($a, $b) => [$a['status'] === 'order_now' ? 0 : 1, $a['sku']] <=> [$b['status'] === 'order_now' ? 0 : 1, $b['sku']]);

        return $rows;
    }

    /**
     * @param  numeric-string  $n
     * @return numeric-string
     */
    private function ceil(string $n): string
    {
        $whole = bcadd($n, '0', 0);

        return bcadd(bccomp($n, $whole, 4) > 0 ? bcadd($whole, '1', 0) : $whole, '0', 4);
    }
}
