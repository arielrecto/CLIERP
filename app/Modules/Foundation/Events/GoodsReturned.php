<?php

namespace App\Modules\Foundation\Events;

use Carbon\CarbonImmutable;

/**
 * Raised by Purchasing for each line of a vendor return. Inventory, when switched on, takes the goods
 * out of stock at their average cost. Mirror image of GoodsAccepted.
 */
final class GoodsReturned
{
    /** @param  numeric-string  $quantity  returned quantity in the product's base unit */
    public function __construct(
        public readonly int $companyId,
        public readonly int $productId,
        public readonly ?int $warehouseId,
        public readonly string $quantity,
        public readonly CarbonImmutable $date,
        public readonly string $reference,
        public readonly string $key,
        public readonly ?int $userId,
    ) {}
}
