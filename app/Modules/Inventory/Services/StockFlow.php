<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Foundation\Contracts\IncomingGoods;
use App\Modules\Foundation\Contracts\StockAvailability;
use App\Modules\Foundation\Contracts\StockReservations;
use App\Modules\Foundation\Models\Company;
use App\Modules\Inventory\Models\StockBalance;

/**
 * What is coming in and what is spoken for. Incoming comes from Purchasing's open orders and outgoing from
 * Logistics' deliveries, each only when that module is on. Available is on hand less what deliveries hold.
 */
class StockFlow implements StockAvailability
{
    public function __construct(private IncomingGoods $incoming, private StockReservations $reservations) {}

    public function available(Company $company, int $productId, int $warehouseId): string
    {
        $onHand = StockBalance::withoutGlobalScopes()->where(['company_id' => $company->id, 'product_id' => $productId, 'warehouse_id' => $warehouseId])->value('quantity');
        $held = '0';
        foreach ($this->reservations->reserved($company) as $r) {
            if ($r['product_id'] === $productId && $r['warehouse_id'] === $warehouseId) {
                $held = bcadd($held, $r['quantity'], 4);
            }
        }

        return bcsub($this->num($onHand), $held, 4);
    }

    /** @return list<array{product_id: int, warehouse_id: int, quantity: numeric-string, reference: string, party: string|null, scheduled: string|null, status: string, href: string}> */
    public function outgoingLines(Company $company): array
    {
        return $this->reservations->reserved($company);
    }

    /** @return list<array{product_id: int, quantity: numeric-string, reference: string, party: string|null, expected: string|null, href: string}> */
    public function incomingLines(Company $company): array
    {
        return $this->incoming->expected($company);
    }

    /**
     * Totals per product.
     *
     * @return array<int, numeric-string>
     */
    public function incomingByProduct(Company $company): array
    {
        $out = [];
        foreach ($this->incoming->expected($company) as $l) {
            $out[$l['product_id']] = bcadd($out[$l['product_id']] ?? '0', $l['quantity'], 4);
        }

        return $out;
    }

    /**
     * Totals per product and warehouse, keyed "product:warehouse".
     *
     * @return array<string, numeric-string>
     */
    public function outgoingByProductWarehouse(Company $company): array
    {
        $out = [];
        foreach ($this->reservations->reserved($company) as $l) {
            $k = $l['product_id'].':'.$l['warehouse_id'];
            $out[$k] = bcadd($out[$k] ?? '0', $l['quantity'], 4);
        }

        return $out;
    }

    /** @return numeric-string */
    private function num(mixed $v): string
    {
        $s = is_scalar($v) ? (string) $v : '0';

        return is_numeric($s) ? bcadd($s, '0', 4) : '0.0000';
    }
}
