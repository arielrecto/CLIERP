<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $product_id
 * @property numeric-string $quantity
 * @property int|null $unit_id
 * @property numeric-string $factor
 * @property numeric-string $unit_price
 */
class RequisitionLine extends Model
{
    protected $table = 'purchase_requisition_lines';

    protected $fillable = ['purchase_requisition_id', 'product_id', 'quantity', 'unit_id', 'factor', 'unit_price'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'factor' => 'decimal:4', 'unit_price' => 'decimal:4'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}
