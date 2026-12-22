<?php

namespace App\Modules\Foundation\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\Role;
use Illuminate\Support\Facades\DB;

/** Creating a company also sets up its default roles and current fiscal year. */
class CompanyProvisioner
{
    public function __construct(private FiscalPeriodService $periods, private PaymentDefaults $payments, private ActivityLogger $log) {}

    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes): Company
    {
        return DB::transaction(function () use ($attributes) {
            $attributes['settings'] = ($attributes['settings'] ?? []) + ['costing' => 'weighted_average', 'invoice_prefix' => 'SI', 'coa_version' => null];
            $company = Company::create($attributes);
            foreach (config('modules.default_roles') as $name => $permissions) {
                Role::create(['company_id' => $company->id, 'name' => $name, 'permissions' => $permissions]);
            }
            $this->payments->seed($company);
            $this->periods->generateYear($company, now($company->timezone)->year);
            $this->log->log('company.created', "Created company {$company->name}", $company, company: $company);

            return $company;
        });
    }
}
