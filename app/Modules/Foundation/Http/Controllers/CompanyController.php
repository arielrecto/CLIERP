<?php

namespace App\Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\CompanyProvisioner;
use App\Modules\Foundation\Services\CurrentCompany;
use App\Modules\Foundation\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    private const SETTING_KEYS = ['costing', 'invoice_prefix', 'coa_version'];

    public function __construct(private ActivityLogger $log) {}

    public function index(Request $request, CurrentCompany $current): Response
    {
        $user = $request->user();
        $companies = $user->is_super_admin ? Company::orderBy('name')->get() : $user->companies()->orderBy('name')->get();

        return Inertia::render('foundation/Companies', [
            'companies' => $companies->map(fn (Company $c) => $this->row($c, $current))->values(),
            'canCreate' => $user->can('foundation.companies.create'),
        ]);
    }

    /** A new company opens as the same blank sheet a saved one shows. */
    public function create(): Response
    {
        return Inertia::render('foundation/Company', ['company' => null, 'taxClasses' => Company::TAX_CLASSES, 'costingMethods' => Company::COSTING]);
    }

    public function show(Request $request, Company $company, CurrentCompany $current): Response
    {
        abort_unless($request->user()->is_super_admin || $request->user()->companies()->whereKey($company->id)->exists(), 403);

        return Inertia::render('foundation/Company', ['company' => $this->row($company, $current), 'taxClasses' => Company::TAX_CLASSES, 'costingMethods' => Company::COSTING]);
    }

    /** @return array<string, mixed> */
    private function row(Company $c, CurrentCompany $current): array
    {
        return $c->only(['id', 'name', 'legal_name', 'tin', 'tax_class', 'currency', 'timezone', 'status']) + [
            'costing' => $c->setting('costing', 'weighted_average'),
            'invoice_prefix' => $c->setting('invoice_prefix', 'SI'),
            'coa_version' => $c->setting('coa_version'),
            'is_current' => $c->id === $current->id(),
        ];
    }

    public function store(Request $request, CompanyProvisioner $provisioner): RedirectResponse
    {
        $data = $this->validated($request);
        $company = $provisioner->create(
            collect($data)->except(self::SETTING_KEYS)->all() + ['settings' => collect($data)->only(self::SETTING_KEYS)->all()]
        );
        $request->user()->companies()->syncWithoutDetaching([$company->id]);
        $request->user()->roles()->syncWithoutDetaching([$company->roles()->where('name', 'Admin')->value('id')]);
        $request->session()->put('company_id', $company->id);

        Toast::success("Company {$company->name} created.");

        return to_route('foundation.companies.show', $company);
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        abort_unless($request->user()->is_super_admin || $request->user()->companies()->whereKey($company->id)->exists(), 403);
        $data = $this->validated($request, $company);
        $company->update(collect($data)->except(self::SETTING_KEYS)->all() + [
            'settings' => array_merge($company->settings ?? [], collect($data)->only(self::SETTING_KEYS)->all()),
        ]);
        $this->log->log('company.updated', "Updated company {$company->name}", $company, $company->getChanges(), $company);

        Toast::success('Company saved.');

        return back();
    }

    public function switch(Request $request): RedirectResponse
    {
        $data = $request->validate(['company_id' => ['required', 'integer']]);
        $company = $request->user()->accessibleCompanies()->firstWhere('id', $data['company_id']);
        if ($company === null) {
            abort(403);
        }
        $request->session()->put('company_id', $company->id);
        $this->log->log('company.switched', "Switched to {$company->name}", $company, company: $company);

        return redirect()->back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Company $company = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'legal_name' => ['nullable', 'string', 'max:160'],
            'tin' => ['nullable', 'string', 'regex:/^\d{3}-?\d{3}-?\d{3}(-?\d{3,5})?$/', Rule::unique('companies', 'tin')->ignore($company)],
            'tax_class' => ['required', Rule::in(Company::TAX_CLASSES)],
            'currency' => ['required', 'string', 'size:3'],
            'timezone' => ['required', 'timezone'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'costing' => ['required', Rule::in(Company::COSTING)],
            'invoice_prefix' => ['required', 'string', 'max:10', 'alpha_num'],
            'coa_version' => ['nullable', 'string', 'max:40'],
        ]);
    }
}
