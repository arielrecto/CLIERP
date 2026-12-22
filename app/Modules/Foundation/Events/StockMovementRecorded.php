<?php

namespace App\Modules\Foundation\Events;

use Carbon\CarbonImmutable;

/**
 * Raised by Inventory after a movement is written to the stock ledger. It carries plain values only, so
 * Accounting can react without importing Inventory classes (and Inventory works with Accounting switched off).
 *
 * @phpstan-type Kind 'opening'|'receipt'|'issue'|'vendor_return'|'transfer'|'adjustment'
 */
final class StockMovementRecorded
{
    /**
     * @param  string  $kind  opening, receipt, issue, vendor_return, transfer or adjustment
     * @param  numeric-string  $value  Signed stock value: positive adds stock, negative removes it.
     */
    public function __construct(
        public readonly int $companyId,
        public readonly int $movementId,
        public readonly string $kind,
        public readonly string $value,
        public readonly CarbonImmutable $date,
        public readonly string $reference,
        public readonly ?int $userId,
    ) {}
}
