<?php

namespace App\Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $vendor_quotation_id
 * @property int $rfq_line_id
 * @property numeric-string $unit_price
 */
class VendorQuotationLine extends Model
{
    public $timestamps = false;

    protected $table = 'vendor_quotation_lines';

    protected $fillable = ['vendor_quotation_id', 'rfq_line_id', 'unit_price'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['unit_price' => 'decimal:4'];
    }
}
