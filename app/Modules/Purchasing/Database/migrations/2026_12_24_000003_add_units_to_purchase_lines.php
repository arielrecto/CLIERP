<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every purchase line names its unit. RFQ lines get the unit (and how many base units it holds) that requisition and
 * order lines already have, and lines saved in an item's base unit, which used to carry no unit, now name it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rfq_lines', function (Blueprint $t) {
            $t->foreignId('unit_id')->nullable()->after('quantity')->constrained('units');
            $t->decimal('factor', 14, 4)->default(1)->after('unit_id');
        });
        foreach (['purchase_requisition_lines', 'purchase_order_lines', 'rfq_lines'] as $table) {
            DB::table($table)->whereNull('unit_id')->update([
                'unit_id' => DB::raw("(select base_unit_id from products where products.id = {$table}.product_id)"),
                'factor' => 1,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('rfq_lines', function (Blueprint $t) {
            $t->dropConstrainedForeignId('unit_id');
            $t->dropColumn('factor');
        });
    }
};
