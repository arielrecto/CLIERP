<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Reorder point and refill-to level for one item in one warehouse.
        Schema::create('stock_levels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('products');
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->decimal('min_level', 15, 4);
            $t->decimal('max_level', 15, 4);
            $t->timestamps();
            $t->unique(['company_id', 'product_id', 'warehouse_id']);
        });

        Schema::create('stock_counts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->date('count_date');
            $t->string('status', 20); // draft, posted
            $t->string('note')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->foreignId('posted_by')->nullable()->constrained('users');
            $t->timestamp('posted_at')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'number']);
        });

        Schema::create('stock_count_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('stock_count_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('products');
            $t->decimal('system_quantity', 15, 4); // on hand when the count sheet was made
            $t->decimal('counted_quantity', 15, 4)->nullable();
            $t->decimal('variance_quantity', 15, 4)->nullable(); // set at posting: counted less what was on hand then
            $t->decimal('variance_value', 15, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_count_lines');
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('stock_levels');
    }
};
