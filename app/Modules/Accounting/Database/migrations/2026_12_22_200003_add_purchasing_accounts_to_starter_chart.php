<?php

use App\Modules\Accounting\Services\StarterChart;
use App\Modules\Foundation\Models\Company;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Purchasing posts to Purchases, Office Supplies and Miscellaneous Expense; add them where the starter chart is still in use. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Company::query()->get() as $company) {
            $enabled = DB::table('company_modules')->where('company_id', $company->id)->where('module', 'accounting')->exists();
            if ($enabled && $company->setting('coa_version') === StarterChart::VERSION) {
                app(StarterChart::class)->seed($company);
            }
        }
    }

    public function down(): void {}
};
