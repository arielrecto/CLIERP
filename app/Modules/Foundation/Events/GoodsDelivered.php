<?php

namespace App\Modules\Foundation\Events;

use Carbon\CarbonImmutable;

/**
 * Raised by Logistics for each line of a delivery that reached the customer. Inventory, when switched on,
 * takes the goods out of stock at their average cost, and Accounting, when on, books the cost of sales.
 */
final class GoodsDelivered
{
    /** @param  numeric-string  $quantity  delivered quantity in the product's base unit */
    public function __construct(
        public readonly int $companyId,
        public readonly int $productId,
        public readonly ?int $warehouseId,
        public readonly string $quantity,
        public readonly CarbonImmutable $date,
        public readonly string $reference,
        public readonly string $key,
        public readonly ?int $userId,
        public readonly ?string $sourceType = null,
        public readonly ?int $sourceId = null,
    ) {}
}
