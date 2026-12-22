<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Foundation\Contracts\WarehouseDirectory;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Inventory\Models\Warehouse;

class WarehouseList implements WarehouseDirectory
{
    public function __construct(private CompanyModules $modules) {}

    public function enabledFor(Company $company): bool
    {
        return $this->modules->isEnabled($company, 'inventory');
    }

    public function active(Company $company): array
    {
        $list = [];
        $warehouses = Warehouse::withoutGlobalScopes()->where(['company_id' => $company->id, 'is_active' => true])->orderByDesc('is_default')->orderBy('code')->get();
        foreach ($warehouses as $w) {
            $list[] = ['id' => $w->id, 'code' => $w->code, 'name' => $w->name, 'is_default' => $w->is_default];
        }

        return $list;
    }
}
