<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('code', 20);
            $t->string('name');
            $t->string('address')->nullable();
            $t->boolean('is_default')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'code']);
        });

        // The stock ledger: one row per movement, never edited. Quantities are in the product's base unit.
        Schema::create('stock_ledger', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('products');
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->date('movement_date');
            $t->string('type', 20); // opening, receipt, issue, transfer_in, transfer_out, adjustment
            $t->string('reason', 30)->nullable();
            $t->decimal('quantity', 15, 4); // signed: + in, − out
            $t->decimal('unit_cost', 15, 4);
            $t->decimal('value', 15, 2); // signed, same direction as quantity
            $t->decimal('balance_quantity', 15, 4); // on hand in this warehouse after the movement
            $t->decimal('balance_value', 15, 2);
            $t->string('reference', 60);
            $t->string('transfer_group', 36)->nullable();
            $t->string('idempotency_key', 80)->nullable();
            $t->string('note')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->index(['company_id', 'product_id', 'warehouse_id', 'id']);
            $t->index(['company_id', 'movement_date']);
            $t->unique(['company_id', 'idempotency_key']);
        });

        // Running total per product and warehouse, updated in the same transaction as the ledger row.
        Schema::create('stock_balances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('products');
            $t->foreignId('warehouse_id')->constrained('warehouses');
            $t->decimal('quantity', 15, 4)->default(0);
            $t->decimal('value', 15, 2)->default(0);
            $t->timestamps();
            $t->unique(['company_id', 'product_id', 'warehouse_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('stock_ledger');
        Schema::dropIfExists('warehouses');
    }
};
