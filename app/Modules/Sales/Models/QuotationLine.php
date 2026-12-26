<?php

namespace App\Modules\Sales\Models;

use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $quotation_id
 * @property int $product_id
 * @property numeric-string $quantity
 * @property numeric-string $free_quantity
 * @property int|null $unit_id
 * @property numeric-string $factor
 * @property numeric-string $unit_price
 * @property numeric-string $tax_rate
 * @property numeric-string $amount
 * @property numeric-string $tax
 * @property string|null $rule_name
 */
class QuotationLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['quotation_id', 'product_id', 'quantity', 'free_quantity', 'unit_id', 'factor', 'unit_price', 'tax_rate', 'amount', 'tax', 'rule_name'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'free_quantity' => 'decimal:4', 'factor' => 'decimal:4', 'unit_price' => 'decimal:4', 'tax_rate' => 'decimal:4', 'amount' => 'decimal:2', 'tax' => 'decimal:2'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}
