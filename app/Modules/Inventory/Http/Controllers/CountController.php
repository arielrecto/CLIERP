<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Inventory\Http\Concerns\ReportsStockRuleBreaks;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CountService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CountController extends Controller
{
    use ReportsStockRuleBreaks, ResolvesCompany;

    public function __construct(private CountService $service) {}

    public function index(): Response
    {
        $company = $this->company();
        $counts = StockCount::with(['warehouse:id,code,name', 'lines.product:id,sku,name,base_unit_id', 'lines.product.baseUnit:id,abbreviation'])->orderByDesc('id')->paginate(15)->withQueryString();

        return Inertia::render('inventory/Counts', [
            'counts' => $counts->through(fn (StockCount $c) => [
                'id' => $c->id, 'number' => $c->number, 'warehouse' => $c->warehouse?->name, 'date' => $c->count_date->toDateString(), 'status' => $c->status, 'note' => $c->note,
                'counted' => $c->lines->whereNotNull('counted_quantity')->count(), 'items' => $c->lines->count(),
                'variance_value' => number_format((float) $c->lines->sum('variance_value'), 2, '.', ''),
                'lines' => $c->lines->map(fn ($l) => [
                    'id' => $l->id, 'sku' => $l->product?->sku, 'name' => $l->product?->name, 'unit' => $l->product?->baseUnit?->abbreviation, 'system' => (string) $l->system_quantity,
                    'counted' => $l->counted_quantity === null ? null : (string) $l->counted_quantity, 'variance' => $l->variance_quantity === null ? null : (string) $l->variance_quantity,
                    'variance_value' => $l->variance_value === null ? null : (string) $l->variance_value,
                ]),
            ]),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name']),
            'today' => now($company->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->company();
        $data = $request->validate(['warehouse_id' => ['required', 'integer'], 'count_date' => ['required', 'date'], 'note' => ['nullable', 'string', 'max:255']]);
        $warehouse = Warehouse::withoutGlobalScopes()->where('company_id', $company->id)->find((int) $data['warehouse_id']);
        $count = $this->guard(fn () => $this->service->start($company, $this->user($request), $warehouse ?? new Warehouse, CarbonImmutable::parse($data['count_date'], $company->timezone), $data['note'] ?? null), 'warehouse_id');
        Toast::success("Started {$count->number}. Enter what was counted.");

        return back();
    }

    public function update(Request $request, StockCount $count): RedirectResponse
    {
        $data = $request->validate(['counted' => ['required', 'array'], 'counted.*' => ['nullable', 'numeric', 'min:0', 'max:999999999']]);
        $this->guard(fn () => $this->service->record($count, $data['counted']), 'counted');
        Toast::success('Counted quantities saved.');

        return back();
    }

    public function post(Request $request, StockCount $count): RedirectResponse
    {
        $this->guard(fn () => $this->service->post($count, $this->company(), $this->user($request)), 'counted');
        Toast::success("Posted {$count->number}; variances are in the stock ledger.");

        return back();
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
