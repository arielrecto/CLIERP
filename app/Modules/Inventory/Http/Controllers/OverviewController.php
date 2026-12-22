<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\ReplenishmentReport;
use App\Modules\Inventory\Services\StockFlow;
use App\Modules\Products\Models\Product;
use Inertia\Inertia;
use Inertia\Response;

/** Inventory's landing tab: value, flow of the last month and what needs attention. */
class OverviewController extends Controller
{
    use ResolvesCompany;

    public function __invoke(ReplenishmentReport $replenishment, StockFlow $flow): Response
    {
        $company = $this->company();
        $month = now($company->timezone)->startOfMonth()->toDateString();
        $balances = StockBalance::with('warehouse:id,code,name')->where('quantity', '>', 0)->get();
        $byWarehouse = $balances->groupBy('warehouse_id')->map(fn ($g) => ['name' => $g->first()->warehouse?->name, 'value' => number_format((float) $g->sum('value'), 2, '.', ''), 'items' => $g->count()])->values();
        $moves = StockMovement::whereDate('movement_date', '>=', $month);
        $losses = StockMovement::where('type', 'adjustment')->where('value', '<', 0)->whereDate('movement_date', '>=', $month)->toBase()->sum('value');

        $incoming = $flow->incomingLines($company);
        $outgoing = $flow->outgoingLines($company);
        $products = Product::with('baseUnit:id,abbreviation')->whereIn('id', array_unique([...array_column($incoming, 'product_id'), ...array_column($outgoing, 'product_id')]))->get()->keyBy('id');
        $warehouses = Warehouse::pluck('code', 'id');
        $describe = fn (array $l) => ['sku' => $products[$l['product_id']]->sku ?? null, 'name' => $products[$l['product_id']]->name ?? null, 'unit' => $products[$l['product_id']]->baseUnit->abbreviation ?? null, 'quantity' => $l['quantity'], 'reference' => $l['reference'], 'party' => $l['party'], 'href' => $l['href']];

        return Inertia::render('inventory/Overview', [
            'incoming' => [
                'orders' => count(array_unique(array_column($incoming, 'reference'))), 'lines' => count($incoming),
                'overdue' => count(array_filter($incoming, fn (array $l) => $l['expected'] !== null && $l['expected'] < now($company->timezone)->toDateString())),
                'items' => array_map(fn (array $l) => [...$describe($l), 'expected' => $l['expected']], array_slice($incoming, 0, 8)),
            ],
            'outgoing' => [
                'deliveries' => count(array_unique(array_column($outgoing, 'reference'))), 'lines' => count($outgoing),
                'items' => array_map(fn (array $l) => [...$describe($l), 'scheduled' => $l['scheduled'], 'status' => $l['status'], 'warehouse' => $warehouses[$l['warehouse_id']] ?? null], array_slice($outgoing, 0, 8)),
            ],
            'kpis' => [
                'value' => number_format((float) $balances->sum('value'), 2, '.', ''),
                'items' => $balances->pluck('product_id')->unique()->count(),
                'warehouses' => Warehouse::where('is_active', true)->count(),
                'movements' => (clone $moves)->count(),
                'losses' => number_format(abs((float) $losses), 2, '.', ''),
            ],
            'flow' => [
                'receipts' => (clone $moves)->where('type', 'receipt')->count(),
                'issues' => (clone $moves)->where('type', 'issue')->count(),
                'transfers' => (clone $moves)->where('type', 'transfer_out')->count(),
                'adjustments' => (clone $moves)->where('type', 'adjustment')->count(),
                'reorder' => count(array_filter($replenishment->rows($company), fn ($r) => $r['status'] === 'order_now')),
                'counts_open' => StockCount::where('status', StockCount::DRAFT)->count(),
            ],
            'byWarehouse' => $byWarehouse,
            'recent' => StockMovement::with(['product:id,sku,name', 'warehouse:id,code'])->orderByDesc('movement_date')->orderByDesc('id')->limit(6)->get()->map(fn (StockMovement $m) => [
                'date' => $m->movement_date->toDateString(), 'type' => $m->type, 'name' => $m->product?->name, 'warehouse' => $m->warehouse?->code, 'quantity' => (string) $m->quantity, 'reference' => $m->reference,
            ]),
        ]);
    }
}
