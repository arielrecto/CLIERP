<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The department a requisition is for, chosen from Employees' departments. No foreign key: that table belongs to
 * another module, which may be off. The name stays in "department" so lists and history read without Employees.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_requisitions', function (Blueprint $t) {
            $t->unsignedBigInteger('department_id')->nullable()->after('department');
            $t->index(['company_id', 'department_id']);
        });
        // Requisitions typed before this link to the department of the same name, where Employees has one.
        if (Schema::hasTable('departments')) {
            foreach (DB::table('departments')->whereNull('deleted_at')->get(['id', 'company_id', 'name']) as $d) {
                DB::table('purchase_requisitions')->where('company_id', $d->company_id)->where('department', $d->name)->whereNull('department_id')->update(['department_id' => $d->id]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('purchase_requisitions', function (Blueprint $t) {
            $t->dropIndex(['company_id', 'department_id']);
            $t->dropColumn('department_id');
        });
    }
};
