<?php

namespace App\Modules\Foundation\Contracts;

use App\Models\User;
use App\Modules\Foundation\Models\Company;

/** What Sales may ask of Logistics: put an order on the delivery list, and see what is already on it. */
interface DeliveryRequests
{
    public function enabledFor(Company $company): bool;

    /**
     * Makes a draft delivery for the order. Stock is already reserved by the order, so the delivery does not reserve it again.
     *
     * @param  array{customer_name: string, address: string, phone: string|null, reference: string, warehouse_id: int, scheduled_for: string, notes: string|null}  $header
     * @param  list<array{product_id: int, quantity: numeric-string}>  $lines  base units
     * @return string the delivery receipt number
     */
    public function request(Company $company, User $user, array $header, array $lines, string $sourceType, int $sourceId): string;

    /**
     * Quantities on deliveries for this source that have not finished (not delivered, failed or cancelled).
     *
     * @return array<int, numeric-string> product id => base units
     */
    public function open(Company $company, string $sourceType, int $sourceId): array;
}
