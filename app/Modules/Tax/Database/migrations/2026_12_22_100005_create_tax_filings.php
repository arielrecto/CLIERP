<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_filings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('form', 12);
            $t->date('period_start');
            $t->date('period_end');
            $t->date('due_date')->nullable();
            $t->string('status', 12)->default('draft');
            $t->decimal('amount', 15, 2)->nullable();
            $t->string('reference')->nullable();
            $t->date('filed_on')->nullable();
            $t->string('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['company_id', 'form', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_filings');
    }
};
