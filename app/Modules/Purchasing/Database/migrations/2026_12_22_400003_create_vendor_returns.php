<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_order_lines', function (Blueprint $t) {
            $t->decimal('returned_quantity', 15, 4)->default(0)->after('invoiced_quantity');
        });

        Schema::create('vendor_returns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->foreignId('vendor_id')->constrained('contacts');
            $t->foreignId('purchase_order_id')->constrained();
            $t->unsignedBigInteger('warehouse_id')->nullable(); // Inventory's warehouse, if that module is on
            $t->date('return_date');
            $t->string('reason');
            $t->string('status', 20); // pending, approved, rejected
            $t->string('debit_memo_number', 30)->nullable();
            $t->string('journal_number', 30)->nullable();
            $t->decimal('amount', 15, 2)->default(0); // VAT-exclusive value of what went back
            $t->decimal('vat', 15, 2)->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->foreignId('decided_by')->nullable()->constrained('users');
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'number']);
            $t->index(['company_id', 'status']);
        });

        Schema::create('vendor_return_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_return_id')->constrained()->cascadeOnDelete();
            $t->foreignId('purchase_order_line_id')->constrained('purchase_order_lines');
            $t->decimal('quantity', 15, 4); // in the order line's unit
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_return_lines');
        Schema::dropIfExists('vendor_returns');
        Schema::table('purchase_order_lines', fn (Blueprint $t) => $t->dropColumn('returned_quantity'));
    }
};
