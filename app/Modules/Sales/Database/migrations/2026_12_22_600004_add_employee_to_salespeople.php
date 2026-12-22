<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A plain id, not a foreign key: the Employees module may not be installed.
        Schema::table('salespeople', fn (Blueprint $t) => $t->unsignedBigInteger('employee_id')->nullable()->after('contact_id')->index());
    }
};
