<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MovementController extends Controller
{
    use ResolvesCompany;

    public function index(Request $request): Response
    {
        $this->company();
        $q = trim((string) $request->query('q', ''));
        $type = in_array($request->query('type'), StockMovement::TYPES, true) ? (string) $request->query('type') : null;
        $warehouse = $request->integer('warehouse') ?: null;

        $movements = StockMovement::with(['product:id,sku,name,base_unit_id', 'product.baseUnit:id,abbreviation', 'warehouse:id,code'])
            ->when($type, fn (Builder $w) => $w->where('type', $type))
            ->when($warehouse, fn (Builder $w) => $w->where('warehouse_id', $warehouse))
            ->when($q !== '', fn (Builder $w) => $w->where(fn (Builder $x) => $x->where('reference', 'like', "%{$q}%")
                ->orWhereHas('product', fn (Builder $p) => $p->where('sku', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%"))))
            ->orderByDesc('movement_date')->orderByDesc('id')->paginate(30)->withQueryString();

        return Inertia::render('inventory/Movements', [
            'filters' => ['q' => $q, 'type' => $type, 'warehouse' => $warehouse],
            'types' => StockMovement::TYPES,
            'warehouses' => Warehouse::orderBy('code')->get(['id', 'code', 'name']),
            'movements' => $movements->through(fn (StockMovement $m) => [
                'id' => $m->id, 'date' => $m->movement_date->toDateString(), 'type' => $m->type, 'reason' => $m->reason, 'reference' => $m->reference,
                'sku' => $m->product?->sku, 'name' => $m->product?->name, 'unit' => $m->product?->baseUnit?->abbreviation, 'warehouse' => $m->warehouse?->code,
                'quantity' => (string) $m->quantity, 'unit_cost' => (string) $m->unit_cost, 'value' => (string) $m->value,
                'balance_quantity' => (string) $m->balance_quantity, 'note' => $m->note,
            ]),
        ]);
    }
}
