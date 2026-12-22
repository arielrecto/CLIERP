<?php

namespace App\Modules\Products\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\Unit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UnitController extends Controller
{
    use ResolvesCompany;

    public function index(): Response
    {
        $this->company();
        $used = Product::query()->selectRaw('base_unit_id as u')->union(Product::query()->selectRaw('purchase_unit_id'))->union(Product::query()->selectRaw('sales_unit_id'))
            ->pluck('u')->filter()->all();

        return Inertia::render('products/Units', [
            'units' => Unit::orderBy('name')->get()->map(fn (Unit $u) => ['id' => $u->id, 'name' => $u->name, 'abbreviation' => $u->abbreviation, 'in_use' => in_array($u->id, $used, true)]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Unit::create($this->validated($request));
        Toast::success('Unit created.');

        return back();
    }

    public function update(Request $request, Unit $unit): RedirectResponse
    {
        $unit->update($this->validated($request, $unit));
        Toast::success('Unit saved.');

        return back();
    }

    /** @return array{name: string, abbreviation: string} */
    private function validated(Request $request, ?Unit $unit = null): array
    {
        $company = $this->company();
        $unique = fn (string $col) => Rule::unique('units', $col)->where('company_id', $company->id)->ignore($unit);

        /** @var array{name: string, abbreviation: string} */
        return $request->validate([
            'name' => ['required', 'string', 'max:40', $unique('name')],
            'abbreviation' => ['required', 'string', 'max:10', $unique('abbreviation')],
        ]);
    }
}
