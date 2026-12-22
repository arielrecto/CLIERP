<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Listeners\PostStockMovementToLedger;
use App\Modules\Foundation\Contracts\InventoryValuation;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;
use Carbon\CarbonInterface;

/** The stock ledger must equal the GL inventory account. Only meaningful when both modules are on. */
class InventoryReconciliation
{
    public function __construct(private CompanyModules $modules, private LedgerReport $ledger) {}

    /** @return array{stock: string, gl: string, difference: string, account: string}|null */
    public function check(Company $company, ?CarbonInterface $asOf = null): ?array
    {
        if (! $this->modules->isEnabled($company, 'accounting') || ! $this->modules->isEnabled($company, 'inventory') || ! app()->bound(InventoryValuation::class)) {
            return null;
        }
        $stock = app(InventoryValuation::class)->totalValue($company);
        $gl = $this->ledger->balance($company, PostStockMovementToLedger::INVENTORY, $asOf);

        return ['stock' => $stock, 'gl' => $gl, 'difference' => bcsub($stock, $gl, 2), 'account' => PostStockMovementToLedger::INVENTORY];
    }
}
