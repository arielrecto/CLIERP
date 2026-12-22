<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $t->string('customer_type', 20)->default('trade'); // trade, member, walk_in
            $t->boolean('credit_hold')->default(false);
            $t->string('hold_reason', 160)->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'contact_id']);
        });

        Schema::create('price_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('kind', 20); // price_list, deal, promo
            $t->string('audience', 20)->default('all'); // all, type, customer
            $t->string('customer_type', 20)->nullable();
            $t->unsignedBigInteger('contact_id')->nullable();
            $t->unsignedBigInteger('product_id')->nullable(); // null: every product
            $t->string('rule', 20); // percent, volume, fixed, free_goods
            $t->decimal('percent', 7, 4)->nullable();
            $t->decimal('fixed_price', 15, 4)->nullable();
            $t->decimal('min_quantity', 15, 4)->nullable();
            $t->decimal('buy_quantity', 15, 4)->nullable();
            $t->decimal('get_quantity', 15, 4)->nullable();
            $t->date('valid_from')->nullable();
            $t->date('valid_to')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['company_id', 'is_active']);
        });

        Schema::create('quotations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->foreignId('contact_id')->constrained('contacts');
            $t->date('quote_date');
            $t->date('valid_until');
            $t->string('status', 20); // draft, sent, accepted, declined, converted
            $t->decimal('subtotal', 15, 2)->default(0);
            $t->decimal('tax_total', 15, 2)->default(0);
            $t->decimal('total', 15, 2)->default(0);
            $t->string('notes', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['company_id', 'number']);
            $t->index(['company_id', 'status']);
        });

        Schema::create('quotation_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->decimal('quantity', 15, 4);
            $t->decimal('free_quantity', 15, 4)->default(0);
            $t->foreignId('unit_id')->nullable()->constrained('units');
            $t->decimal('factor', 15, 4)->default(1);
            $t->decimal('unit_price', 15, 4);
            $t->decimal('tax_rate', 7, 4)->default(0);
            $t->decimal('amount', 15, 2);
            $t->decimal('tax', 15, 2);
            $t->string('rule_name', 120)->nullable();
        });

        Schema::create('sales_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->foreignId('contact_id')->constrained('contacts');
            $t->foreignId('quotation_id')->nullable()->constrained('quotations')->nullOnDelete();
            $t->date('order_date');
            $t->date('delivery_date')->nullable();
            $t->unsignedBigInteger('warehouse_id')->nullable(); // Inventory's warehouse the goods leave from
            $t->string('status', 20); // draft, approved, partially_delivered, delivered, cancelled
            $t->string('delivery_address', 255)->nullable();
            $t->decimal('subtotal', 15, 2)->default(0);
            $t->decimal('tax_total', 15, 2)->default(0);
            $t->decimal('total', 15, 2)->default(0);
            $t->string('notes', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->foreignId('approved_by')->nullable()->constrained('users');
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'number']);
            $t->index(['company_id', 'status']);
        });

        Schema::create('sales_order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->decimal('quantity', 15, 4);
            $t->decimal('free_quantity', 15, 4)->default(0);
            $t->foreignId('unit_id')->nullable()->constrained('units');
            $t->decimal('factor', 15, 4)->default(1);
            $t->decimal('unit_price', 15, 4);
            $t->decimal('tax_rate', 7, 4)->default(0);
            $t->decimal('amount', 15, 2);
            $t->decimal('tax', 15, 2);
            $t->decimal('delivered_quantity', 15, 4)->default(0); // base units
            $t->string('rule_name', 120)->nullable();
        });
    }
};
