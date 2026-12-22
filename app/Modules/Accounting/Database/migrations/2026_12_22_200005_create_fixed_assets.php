<?php

use App\Modules\Accounting\Services\StarterAssetCategories;
use App\Modules\Accounting\Services\StarterChart;
use App\Modules\Foundation\Models\Company;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('asset_account', 5);
            $t->string('accumulated_account', 5)->nullable();
            $t->string('expense_account', 5)->nullable();
            $t->unsignedSmallInteger('life_months')->nullable();
            $t->boolean('depreciable')->default(true);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'name']);
        });

        Schema::create('fixed_assets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number');
            $t->string('name');
            $t->foreignId('asset_category_id')->constrained('asset_categories');
            $t->date('purchase_date');
            $t->decimal('cost', 15, 2);
            $t->decimal('salvage_value', 15, 2)->default(0);
            $t->unsignedSmallInteger('life_months')->nullable();
            $t->decimal('accumulated', 15, 2)->default(0);
            $t->string('status', 20)->default('active');
            $t->string('serial_no')->nullable();
            $t->string('acquisition_journal')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['company_id', 'number']);
        });

        Schema::create('asset_depreciations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixed_asset_id')->constrained()->cascadeOnDelete();
            $t->date('period');
            $t->decimal('amount', 15, 2);
            $t->string('journal_number')->nullable();
            $t->timestamps();
            $t->unique(['fixed_asset_id', 'period']);
        });

        foreach (Company::query()->get() as $company) {
            if (DB::table('company_modules')->where('company_id', $company->id)->where('module', 'accounting')->exists()) {
                if ($company->setting('coa_version') === StarterChart::VERSION) {
                    app(StarterChart::class)->seed($company);
                }
                app(StarterAssetCategories::class)->seed($company);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_depreciations');
        Schema::dropIfExists('fixed_assets');
        Schema::dropIfExists('asset_categories');
    }
};
