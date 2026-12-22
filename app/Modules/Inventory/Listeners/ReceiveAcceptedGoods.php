<?php

namespace App\Modules\Inventory\Listeners;

use App\Models\User;
use App\Modules\Foundation\Events\GoodsAccepted;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockException;
use App\Modules\Inventory\Services\StockLedger;
use App\Modules\Products\Models\Product;

/** Only accepted quantity updates inventory (outline, stock rules). Skips services and non-stocked items. */
class ReceiveAcceptedGoods
{
    public function __construct(private StockLedger $ledger, private CompanyModules $modules) {}

    public function handle(GoodsAccepted $event): void
    {
        $company = Company::find($event->companyId);
        if (! $company || ! $this->modules->isEnabled($company, 'inventory')) {
            return;
        }
        $product = Product::withoutGlobalScopes()->where('company_id', $company->id)->find($event->productId);
        if (! $product || ! $product->is_stocked) {
            return;
        }
        $warehouse = Warehouse::withoutGlobalScopes()->where('company_id', $company->id)
            ->when($event->warehouseId, fn ($q) => $q->whereKey($event->warehouseId), fn ($q) => $q->where('is_default', true))->first();
        if (! $warehouse) {
            throw new StockException('Choose a warehouse to receive into.');
        }

        $this->ledger->receive($company, $product, $warehouse, $event->quantity, $event->unitCost, $event->date, $event->reference, $event->userId ? User::find($event->userId) : null, $event->key);
    }
}
