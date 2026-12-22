<?php

use App\Modules\Accounting\Services\StarterChart;
use App\Modules\Foundation\Models\Company;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The first starter chart used a few codes that differ from the CDA standard chart. Companies that still
 * run the unconfirmed starter chart are corrected here; nothing can have been posted to them yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        $companies = DB::table('accounts')->distinct()->pluck('company_id');
        foreach ($companies as $companyId) {
            $accounts = DB::table('accounts')->where('company_id', $companyId);
            if ((clone $accounts)->where('code', '11120')->where('name', 'Cash in Bank')->exists()) {
                (clone $accounts)->where('code', '11120')->update(['name' => 'Checks & Other Cash Items']);
            }
            $recode = ['31100' => '30130', '40320' => '40330'];
            foreach ($recode as $old => $new) {
                $exists = DB::table('accounts')->where('company_id', $companyId)->where('code', $new)->exists();
                if (! $exists) {
                    DB::table('accounts')->where('company_id', $companyId)->where('code', $old)->update(['code' => $new]);
                }
            }
        }
        // The seeder adds the remaining official accounts the next time a module is enabled; run it now for existing companies.
        foreach (Company::query()->get() as $company) {
            if (DB::table('company_modules')->where('company_id', $company->id)->where('module', 'accounting')->exists()) {
                app(StarterChart::class)->seed($company);
            }
        }
    }

    public function down(): void {}
};
