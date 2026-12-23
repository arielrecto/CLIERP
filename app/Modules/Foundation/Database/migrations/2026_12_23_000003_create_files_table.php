<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One table holds every uploaded file; attachable_* points at the record that owns it (a product, an employee…). */
    public function up(): void
    {
        Schema::create('files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('attachable_type', 40);
            $t->unsignedBigInteger('attachable_id');
            $t->string('collection', 30)->default('documents');
            $t->string('disk', 20);
            $t->string('path');
            $t->string('name');
            $t->string('mime', 120)->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->unsignedBigInteger('uploaded_by')->nullable();
            $t->timestamps();
            $t->index(['attachable_type', 'attachable_id', 'collection']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('files');
    }
};
