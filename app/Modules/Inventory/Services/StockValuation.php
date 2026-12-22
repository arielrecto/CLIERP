<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Foundation\Contracts\InventoryValuation;
use App\Modules\Foundation\Models\Company;
use App\Modules\Inventory\Models\StockBalance;

class StockValuation implements InventoryValuation
{
    /** @return numeric-string */
    public function totalValue(Company $company): string
    {
        $sum = StockBalance::withoutGlobalScopes()->where('company_id', $company->id)->sum('value');

        return number_format(round((float) $sum, 2), 2, '.', '');
    }
}
