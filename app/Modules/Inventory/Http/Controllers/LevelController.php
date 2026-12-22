<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\ReplenishmentReport;
use App\Modules\Products\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Reorder points and the report that compares them with what is on hand. */
class LevelController extends Controller
{
    use ResolvesCompany;

    public function index(Request $request, ReplenishmentReport $report, CompanyModules $modules): Response
    {
        $company = $this->company();
        $warehouse = $request->integer('warehouse') ?: null;
        $rows = $report->rows($company, $warehouse);

        return Inertia::render('inventory/Replenishment', [
            'filters' => ['warehouse' => $warehouse],
            'rows' => $rows,
            'kpis' => [
                'order_now' => count(array_filter($rows, fn ($r) => $r['status'] === 'order_now')),
                'watch' => count(array_filter($rows, fn ($r) => $r['status'] === 'watch')),
                'tracked' => count($rows),
            ],
            'windowDays' => ReplenishmentReport::WINDOW_DAYS,
            'warehouses' => Warehouse::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'products' => Product::where(['is_active' => true, 'is_stocked' => true])->orderBy('sku')->get(['id', 'sku', 'name']),
            // Sourcing is Purchasing's job; Inventory only hands the shopping list over by link when that module is on.
            'canSource' => $modules->isEnabled($company, 'purchasing'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->company();
        $data = $request->validate([
            'product_id' => ['required', 'integer'], 'warehouse_id' => ['required', 'integer'],
            'min_level' => ['required', 'numeric', 'min:0', 'max:999999999'], 'max_level' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);
        if ((float) $data['max_level'] < (float) $data['min_level']) {
            throw ValidationException::withMessages(['max_level' => 'The max level cannot be below the reorder point.']);
        }
        if (! Product::where(['id' => $data['product_id'], 'is_stocked' => true])->exists() || ! Warehouse::whereKey($data['warehouse_id'])->exists()) {
            throw ValidationException::withMessages(['product_id' => 'Choose a stocked item and a warehouse of this company.']);
        }
        StockLevel::withoutGlobalScopes()->updateOrCreate(
            ['company_id' => $company->id, 'product_id' => $data['product_id'], 'warehouse_id' => $data['warehouse_id']],
            ['min_level' => $data['min_level'], 'max_level' => $data['max_level']],
        );
        Toast::success('Reorder levels saved.');

        return back();
    }

    public function destroy(StockLevel $level): RedirectResponse
    {
        $level->delete();
        Toast::success('Reorder levels removed.');

        return back();
    }
}
