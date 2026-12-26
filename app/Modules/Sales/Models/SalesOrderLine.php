<?php

namespace App\Modules\Sales\Models;

use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $sales_order_id
 * @property int $product_id
 * @property numeric-string $quantity
 * @property numeric-string $free_quantity
 * @property int|null $unit_id
 * @property numeric-string $factor
 * @property numeric-string $unit_price
 * @property numeric-string $tax_rate
 * @property numeric-string $amount
 * @property numeric-string $tax
 * @property numeric-string $delivered_quantity
 * @property numeric-string $invoiced_quantity
 * @property string|null $rule_name
 */
class SalesOrderLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['sales_order_id', 'product_id', 'quantity', 'free_quantity', 'unit_id', 'factor', 'unit_price', 'tax_rate', 'amount', 'tax', 'delivered_quantity', 'invoiced_quantity', 'rule_name'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4', 'free_quantity' => 'decimal:4', 'factor' => 'decimal:4', 'unit_price' => 'decimal:4', 'tax_rate' => 'decimal:4',
            'amount' => 'decimal:2', 'tax' => 'decimal:2', 'delivered_quantity' => 'decimal:4', 'invoiced_quantity' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Everything to hand over, in the product's base unit: sold plus free.
     *
     * @return numeric-string
     */
    public function baseQuantity(): string
    {
        return bcmul(bcadd((string) $this->quantity, (string) $this->free_quantity, 4), (string) $this->factor, 4);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }
}
