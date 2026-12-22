<?php

namespace App\Modules\Inventory\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\PeriodLockedException;
use App\Modules\Foundation\Services\PostingException;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockException;
use App\Modules\Inventory\Services\StockFlow;
use App\Modules\Inventory\Services\StockLedger;
use App\Modules\Products\Models\Product;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StockController extends Controller
{
    use ResolvesCompany;

    public function __construct(private StockLedger $ledger, private StockFlow $flow) {}

    public function index(Request $request): Response
    {
        $company = $this->company();
        $q = trim((string) $request->query('q', ''));
        $warehouse = $request->integer('warehouse') ?: null;

        $balances = StockBalance::with(['product:id,sku,name,base_unit_id', 'product.baseUnit:id,abbreviation', 'warehouse:id,code,name'])
            ->where('quantity', '!=', 0)
            ->when($warehouse, fn (Builder $w) => $w->where('warehouse_id', $warehouse))
            ->when($q !== '', fn (Builder $w) => $w->whereHas('product', fn (Builder $p) => $p->where('sku', 'like', "%{$q}%")->orWhere('name', 'like', "%{$q}%")))
            ->orderBy('product_id')->orderBy('warehouse_id')->paginate(25)->withQueryString();

        $reserved = $this->flow->outgoingByProductWarehouse($company);
        $incoming = $this->flow->incomingByProduct($company);

        return Inertia::render('inventory/Stock', [
            'filters' => ['q' => $q, 'warehouse' => $warehouse],
            'balances' => $balances->through(fn (StockBalance $b) => [
                'id' => $b->id, 'sku' => $b->product?->sku, 'name' => $b->product?->name, 'unit' => $b->product?->baseUnit?->abbreviation,
                'warehouse' => $b->warehouse?->name, 'warehouse_code' => $b->warehouse?->code,
                'quantity' => (string) $b->quantity, 'value' => (string) $b->value,
                'reserved' => $reserved[$b->product_id.':'.$b->warehouse_id] ?? '0.0000', 'incoming' => $incoming[$b->product_id] ?? '0.0000',
                'average_cost' => bccomp((string) $b->quantity, '0', 4) > 0 ? bcdiv((string) $b->value, (string) $b->quantity, 4) : '0.0000',
            ]),
            'totalValue' => number_format(round((float) StockBalance::when($warehouse, fn (Builder $w) => $w->where('warehouse_id', $warehouse))->sum('value'), 2), 2, '.', ''),
            'products' => Product::where(['is_stocked' => true, 'is_active' => true])->orderBy('sku')->get(['id', 'sku', 'name']),
            'warehouses' => Warehouse::where('is_active', true)->orderByDesc('is_default')->orderBy('code')->get(['id', 'code', 'name', 'is_default']),
            'reasons' => StockMovement::REASONS,
            'today' => CarbonImmutable::now($company->timezone)->toDateString(),
        ]);
    }

    public function opening(Request $request): RedirectResponse
    {
        $data = $request->validate([
            ...$this->targetRules(),
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'unit_cost' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);

        return $this->run(function () use ($data, $request) {
            $this->ledger->opening($this->company(), $this->product($data), $this->warehouse($data), $this->str($data['quantity']), $this->str($data['unit_cost']), CarbonImmutable::parse($data['date']), $request->user());
            Toast::success('Opening stock recorded.');
        });
    }

    public function adjust(Request $request): RedirectResponse
    {
        $data = $request->validate([
            ...$this->targetRules(),
            'quantity' => ['required', 'numeric', 'not_in:0', 'min:-999999999', 'max:999999999'],
            'reason' => ['required', Rule::in(StockMovement::REASONS)],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->run(function () use ($data, $request) {
            $m = $this->ledger->adjust(
                $this->company(), $this->product($data), $this->warehouse($data), $this->str($data['quantity']), $data['reason'],
                CarbonImmutable::parse($data['date']), $request->user(), isset($data['unit_cost']) ? $this->str($data['unit_cost']) : null, $data['note'] ?? null,
            );
            Toast::success("Adjustment {$m->reference} recorded.");
        });
    }

    public function transfer(Request $request): RedirectResponse
    {
        $company = $this->company();
        $data = $request->validate([
            'product_id' => ['required', Rule::exists('products', 'id')->where('company_id', $company->id)],
            'from_id' => ['required', Rule::exists('warehouses', 'id')->where('company_id', $company->id)],
            'to_id' => ['required', 'different:from_id', Rule::exists('warehouses', 'id')->where('company_id', $company->id)],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'date' => ['required', 'date'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->run(function () use ($data, $request, $company) {
            $moves = $this->ledger->transfer(
                $company, Product::query()->findOrFail((int) $data['product_id']), Warehouse::query()->findOrFail((int) $data['from_id']), Warehouse::query()->findOrFail((int) $data['to_id']),
                $this->str($data['quantity']), CarbonImmutable::parse($data['date']), $request->user(), $data['note'] ?? null,
            );
            Toast::success("Transfer {$moves['out']->reference} recorded.");
        });
    }

    /** @return array<string, mixed> */
    private function targetRules(): array
    {
        $company = $this->company();

        return [
            'product_id' => ['required', Rule::exists('products', 'id')->where('company_id', $company->id)],
            'warehouse_id' => ['required', Rule::exists('warehouses', 'id')->where('company_id', $company->id)],
            'date' => ['required', 'date'],
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function product(array $data): Product
    {
        return Product::query()->findOrFail((int) $data['product_id']);
    }

    /** @param  array<string, mixed>  $data */
    private function warehouse(array $data): Warehouse
    {
        return Warehouse::query()->findOrFail((int) $data['warehouse_id']);
    }

    /** @return numeric-string */
    private function str(mixed $number): string
    {
        return number_format((float) $number, 4, '.', '');
    }

    /** Turns stock and period rule failures into a message under the form. */
    private function run(Closure $action): RedirectResponse
    {
        try {
            $action();
        } catch (StockException|PeriodLockedException $e) {
            throw ValidationException::withMessages(['quantity' => $e->getMessage()]);
        } catch (PostingException $e) {
            throw ValidationException::withMessages(['quantity' => 'The stock movement could not be posted to the ledger: '.$e->getMessage()]);
        }

        return back();
    }
}
