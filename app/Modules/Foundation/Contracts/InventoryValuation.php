<?php

namespace App\Modules\Foundation\Contracts;

use App\Modules\Foundation\Models\Company;

/** What Accounting may ask of Inventory: the total stock value, to reconcile with the ledger. */
interface InventoryValuation
{
    /** @return numeric-string */
    public function totalValue(Company $company): string;
}
