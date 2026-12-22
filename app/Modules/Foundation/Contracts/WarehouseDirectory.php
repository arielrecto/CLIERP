<?php

namespace App\Modules\Foundation\Contracts;

use App\Modules\Foundation\Models\Company;

/** What Purchasing may ask of Inventory: which warehouses can receive goods. */
interface WarehouseDirectory
{
    public function enabledFor(Company $company): bool;

    /** @return list<array{id: int, code: string, name: string, is_default: bool}> */
    public function active(Company $company): array;
}
