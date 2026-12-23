<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WarehouseController extends Controller
{
    use ResolvesCompany;

    public function __construct(private ActivityLogger $log) {}

    public function index(): Response
    {
        $this->company();
        $onHand = StockBalance::where('quantity', '>', 0)->selectRaw('warehouse_id, COUNT(*) as items, SUM(value) as value')->groupBy('warehouse_id')->get()->keyBy('warehouse_id');

        return Inertia::render('inventory/Warehouses', [
            'warehouses' => Warehouse::orderByDesc('is_default')->orderBy('code')->get()->map(fn (Warehouse $w) => [
                'id' => $w->id, 'code' => $w->code, 'name' => $w->name, 'address' => $w->address, 'is_default' => $w->is_default, 'is_active' => $w->is_active,
                'items' => (int) ($onHand->get($w->id)->items ?? 0), 'value' => number_format(round((float) ($onHand->get($w->id)->value ?? 0), 2), 2, '.', ''),
            ]),
        ]);
    }

    /** A blank warehouse on the same sheet; Save creates it. */
    public function create(): Response
    {
        $this->company();

        return Inertia::render('inventory/Warehouse', ['warehouse' => null]);
    }

    public function show(Warehouse $warehouse): Response
    {
        $this->company();
        $held = StockBalance::where('warehouse_id', $warehouse->id)->where('quantity', '>', 0)->selectRaw('COUNT(*) as items, SUM(value) as value')->first();

        return Inertia::render('inventory/Warehouse', ['warehouse' => [
            'id' => $warehouse->id, 'code' => $warehouse->code, 'name' => $warehouse->name, 'address' => $warehouse->address, 'is_default' => $warehouse->is_default, 'is_active' => $warehouse->is_active,
            'items' => (int) ($held->items ?? 0), 'value' => number_format(round((float) ($held->value ?? 0), 2), 2, '.', ''),
        ]]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->company();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/', Rule::unique('warehouses', 'code')->where('company_id', $company->id)],
            'name' => ['required', 'string', 'max:160'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_default' => ['boolean'],
        ]);
        $warehouse = Warehouse::create(['code' => strtoupper($data['code']), 'name' => $data['name'], 'address' => $data['address'] ?? null]);
        if ($data['is_default'] ?? false) {
            $this->makeDefault($warehouse);
        }
        $this->log->log('warehouse.created', "Created warehouse {$warehouse->code}", $warehouse);
        Toast::success('Warehouse created.');

        return redirect("/inventory/warehouses/{$warehouse->id}");
    }

    /** The code stays fixed because stock ledger rows refer to it. A warehouse holding stock cannot be deactivated. */
    public function update(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
        ]);
        $active = $data['is_active'] ?? true;
        $default = $data['is_default'] ?? $warehouse->is_default;

        if (! $active && StockBalance::where('warehouse_id', $warehouse->id)->where('quantity', '>', 0)->exists()) {
            throw ValidationException::withMessages(['is_active' => 'This warehouse still holds stock. Transfer it out first.']);
        }
        if (! $active && ($default)) {
            throw ValidationException::withMessages(['is_active' => 'Make another warehouse the default before deactivating this one.']);
        }

        $warehouse->update(['name' => $data['name'], 'address' => $data['address'] ?? null, 'is_active' => $active]);
        if ($default && ! $warehouse->is_default) {
            $this->makeDefault($warehouse);
        }
        $this->log->log('warehouse.updated', "Updated warehouse {$warehouse->code}", $warehouse);
        Toast::success('Warehouse saved.');

        return back();
    }

    private function makeDefault(Warehouse $warehouse): void
    {
        Warehouse::where('id', '!=', $warehouse->id)->update(['is_default' => false]);
        $warehouse->update(['is_default' => true]);
    }
}
