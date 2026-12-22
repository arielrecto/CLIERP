<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A plain id, not a foreign key: the Contacts module may not be installed.
        Schema::table('employees', fn (Blueprint $t) => $t->unsignedBigInteger('contact_id')->nullable()->after('user_id')->unique());
    }
};
