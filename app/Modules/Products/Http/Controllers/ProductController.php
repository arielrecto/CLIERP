<?php

namespace App\Modules\Products\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    use ResolvesCompany;

    public function __construct(private ActivityLogger $log) {}

    public function index(Request $request): Response
    {
        $this->company();
        $q = trim((string) $request->query('q', ''));
        $type = in_array($request->query('type'), Product::TYPES, true) ? (string) $request->query('type') : null;

        $products = Product::with(['baseUnit', 'purchaseUnit', 'salesUnit'])
            ->when($q !== '', fn (Builder $w) => $w->where(fn (Builder $x) => $x->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")->orWhere('barcode', 'like', "%{$q}%")))
            ->when($type, fn (Builder $w) => $w->where('type', $type))
            ->orderBy('name')->paginate(24)->withQueryString();

        return Inertia::render('products/Products', [
            'filters' => ['q' => $q, 'type' => $type],
            'types' => Product::TYPES,
            'units' => Unit::orderBy('name')->get(['id', 'name', 'abbreviation']),
            'products' => $products->through(fn (Product $p) => $this->present($p)),
        ]);
    }

    /** A blank product on the same sheet; Save creates it. */
    public function create(): Response
    {
        $this->company();

        return Inertia::render('products/Product', ['product' => null, 'types' => Product::TYPES, 'units' => Unit::orderBy('name')->get(['id', 'name', 'abbreviation'])]);
    }

    public function show(Product $product): Response
    {
        $this->company();
        $product->load(['baseUnit', 'purchaseUnit', 'salesUnit']);

        return Inertia::render('products/Product', [
            'product' => $this->present($product) + ['image' => $product->imageData()], 'types' => Product::TYPES, 'units' => Unit::orderBy('name')->get(['id', 'name', 'abbreviation']),
        ]);
    }

    /** @return array<string, mixed> */
    private function present(Product $p): array
    {
        return [
            'id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'barcode' => $p->barcode, 'type' => $p->type,
            'can_buy' => $p->can_buy, 'can_sell' => $p->can_sell, 'is_stocked' => $p->is_stocked,
            'is_consumed' => $p->is_consumed, 'is_asset' => $p->is_asset, 'is_active' => $p->is_active,
            'base_unit_id' => $p->base_unit_id, 'purchase_unit_id' => $p->purchase_unit_id, 'purchase_factor' => (float) $p->purchase_factor,
            'sales_unit_id' => $p->sales_unit_id, 'sales_factor' => (float) $p->sales_factor, 'list_price' => (float) $p->list_price,
            'base_unit' => $p->baseUnit->abbreviation,
            'purchase_unit' => $p->purchaseUnit?->abbreviation, 'sales_unit' => $p->salesUnit?->abbreviation,
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $product = Product::create($this->validated($request));
        $this->log->log('product.created', "Created product {$product->sku}", $product);
        Toast::success('Product created.');

        return redirect("/products/items/{$product->id}");
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $product->update($this->validated($request, $product));
        $this->log->log('product.updated', "Updated product {$product->sku}", $product);
        Toast::success('Product saved.');

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Product $product = null): array
    {
        $company = $this->company();
        $unit = Rule::exists('units', 'id')->where('company_id', $company->id);

        $data = $request->validate([
            'sku' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('products', 'sku')->where('company_id', $company->id)->ignore($product)],
            'name' => ['required', 'string', 'max:200'],
            'barcode' => ['nullable', 'string', 'max:64'],
            'type' => ['required', Rule::in(Product::TYPES)],
            'can_buy' => ['boolean'], 'can_sell' => ['boolean'], 'is_stocked' => ['boolean'],
            'is_consumed' => ['boolean'], 'is_asset' => ['boolean'], 'is_active' => ['boolean'],
            'base_unit_id' => ['required', 'integer', $unit],
            'purchase_unit_id' => ['nullable', 'integer', $unit],
            'purchase_factor' => ['nullable', 'numeric', 'gt:0', 'max:9999999999'],
            'sales_unit_id' => ['nullable', 'integer', $unit],
            'sales_factor' => ['nullable', 'numeric', 'gt:0', 'max:9999999999'],
            'list_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);

        foreach (['can_buy', 'can_sell', 'is_stocked', 'is_consumed', 'is_asset'] as $flag) {
            $data[$flag] ??= false;
        }
        $data['is_active'] ??= true;
        $data['list_price'] ??= 0;

        if ($data['type'] === 'service' && ($data['is_stocked'] || $data['is_consumed'] || $data['is_asset'])) {
            throw ValidationException::withMessages(['is_stocked' => 'A service cannot be stocked, consumed or an asset.']);
        }
        if (! $data['can_buy'] && ! $data['can_sell'] && ! $data['is_consumed'] && ! $data['is_asset']) {
            throw ValidationException::withMessages(['can_buy' => 'Mark the product as bought, sold, consumed or an asset.']);
        }

        // A unit left blank means "same as base", so its factor is 1 whatever was typed.
        foreach (['purchase', 'sales'] as $side) {
            $data["{$side}_factor"] = empty($data["{$side}_unit_id"]) || (int) $data["{$side}_unit_id"] === (int) $data['base_unit_id']
                ? 1 : (float) ($data["{$side}_factor"] ?? 1);
        }

        return $data;
    }
}
