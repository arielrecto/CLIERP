<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A negotiated price rule with one vendor, for one item or for everything they sell us.
        Schema::create('purchase_agreements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->foreignId('vendor_id')->constrained('contacts');
            $t->foreignId('product_id')->nullable()->constrained('products');
            $t->string('type', 20); // volume, tiered, fixed, free_goods, payment_discount, rebate
            $t->decimal('base_price', 15, 4)->nullable();
            $t->json('rule');
            $t->date('valid_from');
            $t->date('valid_to');
            $t->boolean('is_active')->default(true);
            $t->string('notes')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'number']);
        });

        Schema::create('rfqs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->foreignId('requisition_id')->nullable()->constrained('purchase_requisitions');
            $t->date('reply_by');
            $t->string('status', 20); // open, awarded, closed
            $t->foreignId('purchase_order_id')->nullable()->constrained('purchase_orders');
            $t->string('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['company_id', 'number']);
        });

        Schema::create('rfq_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rfq_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('products');
            $t->decimal('quantity', 15, 4);
        });

        // One row per invited vendor; prices arrive later as quotation lines.
        Schema::create('vendor_quotations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rfq_id')->constrained()->cascadeOnDelete();
            $t->foreignId('vendor_id')->constrained('contacts');
            $t->string('status', 20)->default('invited'); // invited, received, awarded, declined
            $t->unsignedSmallInteger('lead_time_days')->nullable();
            $t->foreignId('payment_term_id')->nullable()->constrained('payment_terms');
            $t->decimal('tax_rate', 7, 4)->default(0);
            $t->string('notes')->nullable();
            $t->timestamps();
            $t->unique(['rfq_id', 'vendor_id']);
        });

        Schema::create('vendor_quotation_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_quotation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('rfq_line_id')->constrained('rfq_lines')->cascadeOnDelete();
            $t->decimal('unit_price', 15, 4);
        });
    }

    public function down(): void
    {
        foreach (['vendor_quotation_lines', 'vendor_quotations', 'rfq_lines', 'rfqs', 'purchase_agreements'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
