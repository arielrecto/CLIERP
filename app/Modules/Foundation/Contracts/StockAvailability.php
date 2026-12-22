<?php

namespace App\Modules\Foundation\Contracts;

use App\Modules\Foundation\Models\Company;

/** What Logistics may ask of Inventory: how much of a product can still be promised from a warehouse. */
interface StockAvailability
{
    /**
     * On hand less what other deliveries already hold.
     *
     * @return numeric-string
     */
    public function available(Company $company, int $productId, int $warehouseId): string;
}
