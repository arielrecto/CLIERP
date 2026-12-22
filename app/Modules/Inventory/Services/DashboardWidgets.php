<?php

namespace App\Modules\Inventory\Services;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Inventory\Models\Warehouse;

/** What Inventory adds to the Dashboard. */
class DashboardWidgets
{
    public function __construct(private StockValuation $valuation) {}

    /** @return array{kpis: list<array{label: string, value: string, note?: string, icon: string, warn?: bool}>, attention: list<array{title: string, detail: string, status: string, href?: string}>} */
    public function for(Company $company, User $user): array
    {
        $warehouses = Warehouse::withoutGlobalScopes()->where(['company_id' => $company->id, 'is_active' => true])->count();

        return [
            'kpis' => [
                ['label' => 'Inventory value', 'value' => '₱'.number_format((float) $this->valuation->totalValue($company), 2), 'note' => $warehouses.' warehouse'.($warehouses === 1 ? '' : 's').', weighted average', 'icon' => 'boxes'],
            ],
            'attention' => [],
        ];
    }
}
