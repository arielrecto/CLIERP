<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Inventory\Http\Concerns\ReportsStockRuleBreaks;
use App\Modules\Inventory\Models\BinLocation;
use App\Modules\Inventory\Models\BinStock;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Models\WarehouseZone;
use App\Modules\Inventory\Services\BinService;
use App\Modules\Products\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The warehouse map: zones, aisles, sections, levels and bins, and which product sits in which bin. */
class LocationController extends Controller
{
    use ReportsStockRuleBreaks, ResolvesCompany;

    public function __construct(private BinService $service) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $warehouses = Warehouse::where('is_active', true)->orderByDesc('is_default')->orderBy('code')->get(['id', 'code', 'name']);
        $current = $warehouses->firstWhere('id', $request->integer('warehouse')) ?? $warehouses->first();

        $bins = collect();
        $awaiting = [];
        $zones = collect();
        if ($current) {
            $zones = WarehouseZone::where('warehouse_id', $current->id)->orderBy('code')->get();
            $stocks = BinStock::with('product:id,sku,name,base_unit_id', 'product.baseUnit:id,abbreviation')->where('warehouse_id', $current->id)->get()->groupBy('bin_location_id');
            $bins = BinLocation::where('warehouse_id', $current->id)->orderBy('code')->get()->map(fn (BinLocation $b) => [
                'id' => $b->id, 'code' => $b->code, 'zone_id' => $b->warehouse_zone_id, 'aisle' => $b->aisle, 'section' => $b->section, 'level' => $b->level, 'bin' => $b->bin, 'active' => $b->is_active,
                'items' => ($stocks[$b->id] ?? collect())->map(fn (BinStock $s) => ['product_id' => $s->product_id, 'sku' => $s->product?->sku, 'name' => $s->product?->name, 'unit' => $s->product?->baseUnit?->abbreviation, 'quantity' => (string) $s->quantity])->values(),
            ]);
            $awaiting = $this->service->awaitingPutAway($company, $current);
        }

        return Inertia::render('inventory/Locations', [
            'warehouses' => $warehouses,
            'warehouse' => $current,
            'zones' => $zones->map(fn (WarehouseZone $z) => ['id' => $z->id, 'code' => $z->code, 'name' => $z->name, 'purpose' => $z->purpose]),
            'bins' => $bins,
            'awaiting' => $awaiting,
            'maxNewBins' => BinService::MAX_NEW_BINS,
        ]);
    }

    public function storeZone(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:10'], 'name' => ['required', 'string', 'max:80'], 'purpose' => ['nullable', 'string', 'max:255']]);
        $this->guard(fn () => $this->service->createZone($this->company(), $warehouse, $data['code'], $data['name'], $data['purpose'] ?? null), 'code');
        Toast::success('Zone added.');

        return back();
    }

    public function generate(Request $request, Warehouse $warehouse): RedirectResponse
    {
        $data = $request->validate([
            'zone_id' => ['nullable', 'integer'], 'aisles' => ['required', 'string', 'max:60'],
            'sections' => ['required', 'integer', 'min:1', 'max:99'], 'levels' => ['required', 'integer', 'min:1', 'max:99'], 'bins' => ['required', 'integer', 'min:1', 'max:99'],
        ]);
        $company = $this->company();
        $zone = ($data['zone_id'] ?? null) ? WarehouseZone::withoutGlobalScopes()->where('company_id', $company->id)->find((int) $data['zone_id']) : null;
        $made = $this->guard(fn () => $this->service->generate($company, $this->user($request), $warehouse, $zone, explode(',', $data['aisles']), (int) $data['sections'], (int) $data['levels'], (int) $data['bins']), 'aisles');
        Toast::success($made === 0 ? 'Those bins already exist.' : "Made {$made} bins.");

        return back();
    }

    public function putAway(Request $request): RedirectResponse
    {
        $data = $request->validate(['bin_id' => ['required', 'integer'], 'product_id' => ['required', 'integer'], 'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999']]);
        $company = $this->company();
        [$bin, $product] = $this->resolve($company->id, (int) $data['bin_id'], (int) $data['product_id']);
        $this->guard(fn () => $this->service->putAway($company, $this->user($request), $product, $bin, $this->service->quantity($data['quantity'])), 'quantity');
        Toast::success("Put away in {$bin->code}.");

        return back();
    }

    public function move(Request $request): RedirectResponse
    {
        $data = $request->validate(['from_id' => ['required', 'integer'], 'to_id' => ['required', 'integer'], 'product_id' => ['required', 'integer'], 'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999']]);
        $company = $this->company();
        [$from, $product] = $this->resolve($company->id, (int) $data['from_id'], (int) $data['product_id']);
        $to = BinLocation::withoutGlobalScopes()->where('company_id', $company->id)->find((int) $data['to_id']);
        if (! $to) {
            abort(404);
        }
        $this->guard(fn () => $this->service->move($company, $this->user($request), $product, $from, $to, $this->service->quantity($data['quantity'])), 'quantity');
        Toast::success("Moved to {$to->code}.");

        return back();
    }

    public function retire(Request $request, BinLocation $bin): RedirectResponse
    {
        $this->guard(fn () => $this->service->retire($this->company(), $this->user($request), $bin), 'bin');
        Toast::success($bin->is_active ? "Bin {$bin->code} reopened." : "Bin {$bin->code} retired.");

        return back();
    }

    /** @return array{0: BinLocation, 1: Product} */
    private function resolve(int $companyId, int $binId, int $productId): array
    {
        $bin = BinLocation::withoutGlobalScopes()->where('company_id', $companyId)->find($binId);
        $product = Product::withoutGlobalScopes()->where('company_id', $companyId)->find($productId);
        if (! $bin || ! $product) {
            abort(404);
        }

        return [$bin, $product];
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
