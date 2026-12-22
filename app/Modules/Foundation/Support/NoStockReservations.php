<?php

namespace App\Modules\Foundation\Support;

use App\Modules\Foundation\Contracts\StockReservations;
use App\Modules\Foundation\Models\Company;

/** Used when nothing reserves stock, so Inventory still works alone. */
final class NoStockReservations implements StockReservations
{
    public function reserved(Company $company): array
    {
        return [];
    }
}
