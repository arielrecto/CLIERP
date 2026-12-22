<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_lines', function (Blueprint $t) {
            $t->decimal('invoiced_quantity', 15, 4)->default(0)->after('delivered_quantity'); // sales units
        });

        Schema::create('sales_invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->foreignId('contact_id')->constrained('contacts');
            $t->foreignId('sales_order_id')->nullable()->constrained('sales_orders')->nullOnDelete();
            $t->date('invoice_date');
            $t->date('due_date');
            $t->string('status', 20); // draft, posted, void
            $t->decimal('subtotal', 15, 2)->default(0);
            $t->decimal('tax_total', 15, 2)->default(0);
            $t->decimal('total', 15, 2)->default(0);
            $t->decimal('paid_amount', 15, 2)->default(0);
            $t->decimal('credited_amount', 15, 2)->default(0);
            $t->string('journal_number', 30)->nullable();
            $t->string('notes', 255)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['company_id', 'number']);
            $t->index(['company_id', 'status', 'due_date']);
        });

        Schema::create('sales_invoice_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sales_invoice_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sales_order_line_id')->nullable()->constrained('sales_order_lines')->nullOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->decimal('quantity', 15, 4);
            $t->decimal('unit_price', 15, 4);
            $t->decimal('tax_rate', 7, 4)->default(0);
            $t->decimal('amount', 15, 2);
            $t->decimal('tax', 15, 2);
            $t->decimal('credited_quantity', 15, 4)->default(0);
        });

        Schema::create('credit_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->foreignId('sales_invoice_id')->constrained('sales_invoices');
            $t->date('note_date');
            $t->string('reason', 255);
            $t->decimal('subtotal', 15, 2)->default(0);
            $t->decimal('tax_total', 15, 2)->default(0);
            $t->decimal('total', 15, 2)->default(0);
            $t->string('journal_number', 30)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['company_id', 'number']);
        });

        Schema::create('credit_note_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('credit_note_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sales_invoice_line_id')->constrained('sales_invoice_lines');
            $t->decimal('quantity', 15, 4);
            $t->decimal('amount', 15, 2);
            $t->decimal('tax', 15, 2);
        });

        Schema::create('receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->foreignId('contact_id')->constrained('contacts');
            $t->date('receipt_date');
            $t->unsignedBigInteger('payment_method_id')->nullable();
            $t->string('account_code', 20); // where the money was put: cash, checks on hand, or a bank account
            $t->string('reference', 60)->nullable();
            $t->decimal('amount', 15, 2);
            $t->string('status', 20); // to_deposit, deposited, banked
            $t->date('deposited_on')->nullable();
            $t->string('journal_number', 30)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['company_id', 'number']);
        });

        Schema::create('receipt_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('receipt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sales_invoice_id')->constrained('sales_invoices');
            $t->decimal('amount', 15, 2);
        });
    }
};
