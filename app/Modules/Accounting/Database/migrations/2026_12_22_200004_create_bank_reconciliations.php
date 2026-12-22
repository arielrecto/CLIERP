<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_reconciliations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('account_id')->constrained('accounts');
            $t->date('statement_date');
            $t->decimal('statement_balance', 15, 2);
            $t->unsignedInteger('cleared_count');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['company_id', 'account_id', 'statement_date']);
        });

        // Journal lines are immutable, so "cleared" is recorded here instead of on the line.
        Schema::create('reconciled_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bank_reconciliation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('journal_line_id')->unique()->constrained('journal_lines');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciled_lines');
        Schema::dropIfExists('bank_reconciliations');
    }
};
