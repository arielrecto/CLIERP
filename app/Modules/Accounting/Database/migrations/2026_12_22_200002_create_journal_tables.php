<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('number', 30);
            $t->date('entry_date');
            $t->string('memo', 255);
            // Where the entry came from: "manual", or a module's document ("stock_movement:12").
            $t->string('source', 40)->default('manual');
            // Stops a source document from being posted twice.
            $t->string('idempotency_key', 80)->nullable();
            $t->foreignId('reverses_id')->nullable()->constrained('journal_entries');
            $t->foreignId('reversed_by_id')->nullable()->constrained('journal_entries');
            $t->foreignId('posted_by')->nullable()->constrained('users');
            $t->timestamps();
            $t->unique(['company_id', 'number']);
            $t->unique(['company_id', 'idempotency_key']);
            $t->index(['company_id', 'entry_date']);
        });

        Schema::create('journal_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('journal_entry_id')->constrained()->cascadeOnDelete();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('account_id')->constrained('accounts');
            $t->date('entry_date');
            $t->decimal('debit', 15, 2)->default(0);
            $t->decimal('credit', 15, 2)->default(0);
            $t->string('memo', 255)->nullable();
            $t->timestamps();
            $t->index(['company_id', 'account_id', 'entry_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
    }
};
