<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('contacts')->nullOnDelete();
            $t->string('name');
            $t->string('kind', 10)->default('company');
            $t->string('email')->nullable();
            $t->string('phone', 40)->nullable();
            $t->string('tin', 20)->nullable();
            $t->boolean('is_customer')->default(false);
            $t->boolean('is_vendor')->default(false);
            $t->boolean('is_member')->default(false);
            $t->foreignId('payment_term_id')->nullable()->constrained('payment_terms')->nullOnDelete();
            $t->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
            $t->decimal('credit_limit', 14, 2)->default(0);
            $t->string('withholding_atc', 10)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->index(['company_id', 'name']);
        });

        Schema::create('contact_addresses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $t->string('type', 10);
            $t->string('line1');
            $t->string('city')->nullable();
            $t->string('province')->nullable();
            $t->string('postal_code', 10)->nullable();
            $t->timestamps();
            $t->unique(['contact_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_addresses');
        Schema::dropIfExists('contacts');
    }
};
