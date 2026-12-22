<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Inventory\Models\StockBalance;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ValuationController extends Controller
{
    use ResolvesCompany;

    public function __invoke(Request $request): Response
    {
        $this->company();
        $balances = StockBalance::with(['product:id,sku,name,base_unit_id', 'product.baseUnit:id,abbreviation', 'warehouse:id,code,name'])->where('quantity', '>', 0)->get();
        $total = number_format((float) $balances->sum('value'), 2, '.', '');

        return Inertia::render('inventory/Valuation', [
            'total' => $total,
            'method' => 'Weighted average',
            'byWarehouse' => $balances->groupBy('warehouse_id')->map(fn ($g) => ['name' => $g->first()->warehouse?->name, 'items' => $g->count(), 'value' => number_format((float) $g->sum('value'), 2, '.', '')])->sortByDesc(fn ($w) => (float) $w['value'])->values(),
            'items' => $balances->map(fn (StockBalance $b) => [
                'sku' => $b->product?->sku, 'name' => $b->product?->name, 'unit' => $b->product?->baseUnit?->abbreviation, 'warehouse' => $b->warehouse?->code,
                'quantity' => (string) $b->quantity, 'average_cost' => bccomp((string) $b->quantity, '0', 4) > 0 ? bcdiv((string) $b->value, (string) $b->quantity, 4) : '0.0000', 'value' => (string) $b->value,
                'share' => (float) $total > 0 ? round((float) $b->value / (float) $total * 100, 1) : 0,
            ])->sortByDesc(fn ($i) => (float) $i['value'])->values(),
        ]);
    }
}
