<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A named area of a warehouse: dry goods, feeds, receiving dock.
        Schema::create('warehouse_zones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $t->string('code', 10);
            $t->string('name', 80);
            $t->string('purpose')->nullable();
            $t->timestamps();
            $t->unique(['warehouse_id', 'code']);
        });

        // One shelf position: zone > aisle > section > level > bin. The code is built from the four parts.
        Schema::create('bin_locations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $t->foreignId('warehouse_zone_id')->nullable()->constrained('warehouse_zones')->nullOnDelete();
            $t->string('aisle', 10);
            $t->string('section', 10);
            $t->string('level', 10);
            $t->string('bin', 10);
            $t->string('code', 45);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['warehouse_id', 'code']);
        });

        // How much of an item sits in a bin. What is on hand but in no bin is still at the receiving dock.
        Schema::create('bin_stocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('bin_location_id')->constrained('bin_locations')->cascadeOnDelete();
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->foreignId('product_id')->constrained('products');
            $t->decimal('quantity', 15, 4);
            $t->timestamps();
            $t->unique(['bin_location_id', 'product_id']);
            $t->index(['warehouse_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bin_stocks');
        Schema::dropIfExists('bin_locations');
        Schema::dropIfExists('warehouse_zones');
    }
};
