<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\AssetCategory;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Accounting\Services\FixedAssetService;
use App\Modules\Accounting\Services\JournalException;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\PeriodLockedException;
use App\Modules\Foundation\Support\Toast;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AssetController extends Controller
{
    use ResolvesCompany;

    public function __construct(private FixedAssetService $service, private ActivityLogger $log) {}

    public function index(): Response
    {
        $company = $this->company();
        $assets = FixedAsset::with('category:id,name')->orderBy('number')->get();

        return Inertia::render('accounting/Assets', [
            'assets' => $assets->map(fn (FixedAsset $a) => [
                'id' => $a->id, 'number' => $a->number, 'name' => $a->name, 'category' => $a->category->name ?? '', 'purchased' => $a->purchase_date->toDateString(), 'cost' => (string) $a->cost,
                'salvage' => (string) $a->salvage_value, 'life' => $a->life_months, 'accumulated' => (string) $a->accumulated, 'book' => $a->bookValue(), 'status' => $a->status,
                'monthly' => $a->life_months ? bcdiv(bcsub((string) $a->cost, (string) $a->salvage_value, 2), (string) $a->life_months, 2) : null, 'serial' => $a->serial_no,
            ]),
            'totals' => ['cost' => (string) $assets->sum('cost'), 'accumulated' => (string) $assets->sum('accumulated'), 'book' => (string) ($assets->sum('cost') - $assets->sum('accumulated'))],
            'categories' => AssetCategory::orderBy('name')->get()->map(fn (AssetCategory $c) => [
                'id' => $c->id, 'name' => $c->name, 'asset_account' => $c->asset_account, 'accumulated_account' => $c->accumulated_account, 'expense_account' => $c->expense_account,
                'life_months' => $c->life_months, 'depreciable' => $c->depreciable,
            ]),
            'accounts' => Account::where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'today' => now($company->timezone)->toDateString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'asset_category_id' => ['required', 'integer'], 'purchase_date' => ['required', 'date'],
            'cost' => ['required', 'numeric', 'gt:0', 'max:999999999999'], 'salvage_value' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'life_months' => ['nullable', 'integer', 'min:1', 'max:1200'],
            'serial_no' => ['nullable', 'string', 'max:80'], 'credit_account' => ['nullable', 'regex:/^\d{5}$/'],
        ]);
        $company = $this->company();
        $category = AssetCategory::query()->whereKey($data['asset_category_id'])->firstOrFail();
        $asset = $this->guard(fn () => $this->service->register(
            $company, $request->user() ?? abort(401), $category, $data['name'], CarbonImmutable::parse($data['purchase_date'], $company->timezone),
            (string) $data['cost'], (string) ($data['salvage_value'] ?? '0'), isset($data['life_months']) ? (int) $data['life_months'] : null, $data['serial_no'] ?? null, $data['credit_account'] ?? null,
        ), 'cost');
        Toast::success("Registered {$asset->number}.");

        return back();
    }

    public function depreciate(Request $request): RedirectResponse
    {
        $data = $request->validate(['through' => ['required', 'date']]);
        $company = $this->company();
        $result = $this->guard(fn () => $this->service->runThrough($company, $request->user() ?? abort(401), CarbonImmutable::parse($data['through'], $company->timezone)), 'through');
        Toast::success($result['months'] === 0 ? 'Nothing was due to depreciate.' : "Depreciated {$result['months']} month(s): ₱".number_format((float) $result['amount'], 2).'.');

        return back();
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $company = $this->company();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('asset_categories', 'name')->where('company_id', $company->id)],
            'asset_account' => ['required', 'regex:/^\d{5}$/'], 'depreciable' => ['boolean'], 'accumulated_account' => ['nullable', 'regex:/^\d{5}$/', 'required_if:depreciable,true'],
            'expense_account' => ['nullable', 'regex:/^\d{5}$/', 'required_if:depreciable,true'], 'life_months' => ['nullable', 'integer', 'min:1', 'max:1200'],
        ]);
        foreach (array_filter([$data['asset_account'], $data['accumulated_account'] ?? null, $data['expense_account'] ?? null]) as $code) {
            if (! Account::where('code', $code)->exists()) {
                throw ValidationException::withMessages(['asset_account' => "Account {$code} is not on the chart of accounts."]);
            }
        }
        $category = AssetCategory::create($data + ['depreciable' => true]);
        $this->log->log('asset_category.created', "Created asset category {$category->name}", $category);
        Toast::success('Category created.');

        return back();
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $action
     * @return T
     */
    private function guard(\Closure $action, string $field)
    {
        try {
            return $action();
        } catch (JournalException|PeriodLockedException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
