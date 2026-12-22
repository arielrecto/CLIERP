<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_plans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->string('kind', 12); // flat, tiered, bonus, per_unit
            $t->decimal('rate', 7, 4)->default(0);
            $t->decimal('over_target_rate', 7, 4)->nullable();
            $t->decimal('bonus', 15, 2)->nullable();
            $t->decimal('per_unit', 15, 2)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'name']);
        });

        Schema::create('salespeople', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $t->string('territory')->nullable();
            $t->decimal('monthly_target', 15, 2)->default(0);
            $t->foreignId('commission_plan_id')->nullable()->constrained('commission_plans')->nullOnDelete();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'name']);
        });

        Schema::table('sales_orders', fn (Blueprint $t) => $t->foreignId('salesperson_id')->nullable()->after('contact_id')->constrained('salespeople')->nullOnDelete());
        Schema::table('sales_invoices', fn (Blueprint $t) => $t->foreignId('salesperson_id')->nullable()->after('contact_id')->constrained('salespeople')->nullOnDelete());

        Schema::create('commissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('salesperson_id')->constrained('salespeople');
            $t->date('month');
            $t->decimal('net_sales', 15, 2);
            $t->decimal('units', 15, 4)->default(0);
            $t->decimal('amount', 15, 2);
            $t->string('status', 10)->default('draft');
            $t->string('journal_number')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->date('paid_on')->nullable();
            $t->timestamps();
            $t->unique(['salesperson_id', 'month']);
        });

        // Each invoice or credit note counts toward commission once.
        Schema::create('commission_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('commission_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sales_invoice_id')->nullable()->unique()->constrained('sales_invoices');
            $t->foreignId('credit_note_id')->nullable()->unique()->constrained('credit_notes');
            $t->decimal('net_sales', 15, 2);
            $t->decimal('units', 15, 4)->default(0);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_lines');
        Schema::dropIfExists('commissions');
        Schema::table('sales_invoices', fn (Blueprint $t) => $t->dropConstrainedForeignId('salesperson_id'));
        Schema::table('sales_orders', fn (Blueprint $t) => $t->dropConstrainedForeignId('salesperson_id'));
        Schema::dropIfExists('salespeople');
        Schema::dropIfExists('commission_plans');
    }
};
