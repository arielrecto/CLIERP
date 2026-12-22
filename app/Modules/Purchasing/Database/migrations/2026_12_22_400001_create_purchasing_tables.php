<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_approval_rules', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('label', 80);
            $t->decimal('up_to', 15, 2)->nullable(); // null = no upper limit
            $t->string('permission', 60);
            $t->timestamps();
            $t->unique(['company_id', 'permission']);
        });

        Schema::create('purchase_requisitions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->string('department', 80);
            $t->foreignId('requested_by')->nullable()->constrained('users');
            $t->date('need_by')->nullable();
            $t->string('status', 20)->default('draft');
            $t->decimal('total', 15, 2)->default(0);
            $t->string('notes')->nullable();
            $t->foreignId('decided_by')->nullable()->constrained('users');
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'number']);
            $t->index(['company_id', 'status']);
        });

        Schema::create('purchase_requisition_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_requisition_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('products');
            $t->decimal('quantity', 15, 4);
            $t->foreignId('unit_id')->nullable()->constrained('units');
            $t->decimal('factor', 14, 4)->default(1); // base units in one line unit, copied from the product
            $t->decimal('unit_price', 15, 4); // estimated, VAT-exclusive
            $t->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->foreignId('vendor_id')->constrained('contacts');
            $t->foreignId('requisition_id')->nullable()->constrained('purchase_requisitions');
            $t->foreignId('payment_term_id')->nullable()->constrained('payment_terms');
            $t->date('order_date');
            $t->date('expected_date')->nullable();
            $t->string('status', 20)->default('draft');
            $t->decimal('subtotal', 15, 2)->default(0);
            $t->decimal('tax_total', 15, 2)->default(0);
            $t->decimal('total', 15, 2)->default(0);
            $t->string('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->foreignId('decided_by')->nullable()->constrained('users');
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'number']);
            $t->index(['company_id', 'status']);
        });

        Schema::create('purchase_order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('products');
            $t->decimal('quantity', 15, 4);
            $t->foreignId('unit_id')->nullable()->constrained('units');
            $t->decimal('factor', 14, 4)->default(1);
            $t->decimal('unit_price', 15, 4);
            $t->decimal('tax_rate', 7, 4)->default(0); // snapshot: later rate changes never alter this order
            $t->decimal('amount', 15, 2);
            $t->decimal('tax', 15, 2);
            $t->decimal('accepted_quantity', 15, 4)->default(0);
            $t->decimal('invoiced_quantity', 15, 4)->default(0);
            $t->timestamps();
        });

        Schema::create('goods_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->foreignId('purchase_order_id')->constrained();
            $t->unsignedBigInteger('warehouse_id')->nullable(); // Inventory's warehouse, if that module is on
            $t->date('receipt_date');
            $t->string('note')->nullable();
            $t->foreignId('received_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['company_id', 'number']);
        });

        Schema::create('goods_receipt_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('goods_receipt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_order_line_id')->constrained('purchase_order_lines');
            $t->decimal('received_quantity', 15, 4);
            $t->decimal('accepted_quantity', 15, 4);
            $t->decimal('rejected_quantity', 15, 4)->default(0);
            $t->string('reject_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('purchase_invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('vendor_invoice_no', 60);
            $t->foreignId('vendor_id')->constrained('contacts');
            $t->foreignId('purchase_order_id')->constrained();
            $t->date('invoice_date');
            $t->date('due_date')->nullable();
            $t->string('status', 20); // posted, on_hold
            $t->decimal('subtotal', 15, 2);
            $t->decimal('vat', 15, 2);
            $t->decimal('total', 15, 2);
            $t->decimal('ewt_rate', 7, 4)->default(0);
            $t->decimal('ewt_amount', 15, 2)->default(0);
            $t->decimal('net_payable', 15, 2);
            $t->json('match_issues')->nullable();
            $t->string('journal_number', 30)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            // The same vendor cannot bill the same invoice number twice.
            $t->unique(['company_id', 'vendor_id', 'vendor_invoice_no']);
        });

        Schema::create('purchase_invoice_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_order_line_id')->constrained('purchase_order_lines');
            $t->decimal('quantity', 15, 4);
            $t->decimal('unit_price', 15, 4);
            $t->decimal('tax_rate', 7, 4);
            $t->decimal('amount', 15, 2);
            $t->decimal('tax', 15, 2);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['purchase_invoice_lines', 'purchase_invoices', 'goods_receipt_lines', 'goods_receipts', 'purchase_order_lines', 'purchase_orders', 'purchase_requisition_lines', 'purchase_requisitions', 'purchase_approval_rules'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
