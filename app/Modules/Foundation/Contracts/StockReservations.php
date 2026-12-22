<?php

namespace App\Modules\Foundation\Contracts;

use App\Modules\Foundation\Models\Company;

/** What Inventory may ask of Logistics: stock that is promised to a delivery but has not left yet. */
interface StockReservations
{
    /** @return list<array{product_id: int, warehouse_id: int, quantity: numeric-string, reference: string, party: string|null, scheduled: string|null, status: string, href: string}> */
    public function reserved(Company $company): array;
}
