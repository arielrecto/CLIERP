<?php

namespace Tests\Concerns;

use App\Modules\Foundation\Models\Company;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\Unit;

trait MakesStock
{
    protected function makeProduct(Company $company, string $sku = 'RICE-25', array $attributes = []): Product
    {
        return Product::withoutGlobalScopes()->create($attributes + [
            'company_id' => $company->id, 'is_stocked' => true, 'is_active' => true, 'sku' => $sku, 'name' => "Item {$sku}",
            'base_unit_id' => Unit::withoutGlobalScopes()->where('company_id', $company->id)->firstOrFail()->id,
        ]);
    }

    protected function mainWarehouse(Company $company): Warehouse
    {
        return Warehouse::withoutGlobalScopes()->where(['company_id' => $company->id, 'code' => 'MAIN'])->firstOrFail();
    }

    protected function makeWarehouse(Company $company, string $code = 'ANNEX'): Warehouse
    {
        return Warehouse::withoutGlobalScopes()->create(['company_id' => $company->id, 'code' => $code, 'name' => "Warehouse {$code}", 'is_active' => true, 'is_default' => false]);
    }
}
