<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\AssetCategory;
use App\Modules\Foundation\Models\Company;

/**
 * Starter categories on the CDA property, plant and equipment accounts. The lives are common
 * suggestions only; the accountant confirms them against the company's depreciation policy.
 */
class StarterAssetCategories
{
    /** name => [asset account, accumulated account, life in months] */
    private const CATEGORIES = [
        'Land' => ['14110', null, null],
        'Building and improvements' => ['14130', '14131', 240],
        'Furniture, fixtures and equipment' => ['14180', '14181', 60],
        'Machinery, tools and equipment' => ['14190', '14191', 120],
        'Transportation equipment' => ['14210', '14211', 60],
    ];

    public function seed(Company $company): void
    {
        foreach (self::CATEGORIES as $name => [$asset, $accumulated, $life]) {
            if (! Account::withoutGlobalScopes()->where(['company_id' => $company->id, 'code' => $asset])->exists()) {
                continue;
            }
            AssetCategory::withoutGlobalScopes()->firstOrCreate(['company_id' => $company->id, 'name' => $name], [
                'asset_account' => $asset, 'accumulated_account' => $accumulated, 'expense_account' => $accumulated ? '72530' : null,
                'life_months' => $life, 'depreciable' => $accumulated !== null,
            ]);
        }
    }
}
