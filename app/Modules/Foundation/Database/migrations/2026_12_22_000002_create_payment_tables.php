<?php

use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\PaymentDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_terms', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('type', 20);
            $t->unsignedSmallInteger('days')->default(0);
            $t->decimal('discount_percent', 5, 2)->default(0);
            $t->unsignedSmallInteger('discount_days')->default(0);
            $t->decimal('down_payment_percent', 5, 2)->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'name']);
        });

        Schema::create('payment_methods', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('direction', 10)->default('both');
            $t->string('account_code', 20)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'name']);
        });

        // Companies created before this migration get the starter lists too.
        Company::query()->each(fn (Company $c) => app(PaymentDefaults::class)->seed($c));
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('payment_terms');
    }
};
