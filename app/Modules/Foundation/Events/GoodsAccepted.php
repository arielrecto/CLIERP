<?php

namespace App\Modules\Foundation\Events;

use Carbon\CarbonImmutable;

/**
 * Raised by Purchasing for each receipt line whose accepted quantity should enter stock.
 * Inventory, when switched on, turns it into a stock ledger receipt.
 */
final class GoodsAccepted
{
    /**
     * @param  numeric-string  $quantity  accepted quantity in the product's base unit
     * @param  numeric-string  $unitCost  cost per base unit
     */
    public function __construct(
        public readonly int $companyId,
        public readonly int $productId,
        public readonly ?int $warehouseId,
        public readonly string $quantity,
        public readonly string $unitCost,
        public readonly CarbonImmutable $date,
        public readonly string $reference,
        public readonly string $key,
        public readonly ?int $userId,
    ) {}
}
