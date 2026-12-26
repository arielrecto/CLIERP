<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Lines saved in an item's base unit used to carry no unit; now every sales line names its unit. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['quotation_lines', 'sales_order_lines'] as $table) {
            DB::table($table)->whereNull('unit_id')->update([
                'unit_id' => DB::raw("(select base_unit_id from products where products.id = {$table}.product_id)"),
                'factor' => 1,
            ]);
        }
    }

    public function down(): void {}
};
