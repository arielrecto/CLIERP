<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('name', 40);
            $t->string('abbreviation', 10);
            $t->timestamps();
            $t->unique(['company_id', 'abbreviation']);
            $t->unique(['company_id', 'name']);
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('sku', 40);
            $t->string('name');
            $t->string('barcode', 64)->nullable();
            $t->string('type', 20)->default('goods');
            $t->boolean('can_buy')->default(true);
            $t->boolean('can_sell')->default(true);
            $t->boolean('is_stocked')->default(true);
            $t->boolean('is_consumed')->default(false);
            $t->boolean('is_asset')->default(false);
            $t->foreignId('base_unit_id')->constrained('units');
            $t->foreignId('purchase_unit_id')->nullable()->constrained('units');
            $t->decimal('purchase_factor', 14, 4)->default(1);
            $t->foreignId('sales_unit_id')->nullable()->constrained('units');
            $t->decimal('sales_factor', 14, 4)->default(1);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'sku']);
            $t->index(['company_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
        Schema::dropIfExists('units');
    }
};
