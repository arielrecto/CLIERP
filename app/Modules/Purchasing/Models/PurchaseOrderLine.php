<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Products\Models\Product;
use App\Modules\Products\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_order_id
 * @property int $product_id
 * @property numeric-string $quantity
 * @property int|null $unit_id
 * @property numeric-string $factor
 * @property numeric-string $unit_price
 * @property numeric-string $tax_rate
 * @property numeric-string $amount
 * @property numeric-string $tax
 * @property numeric-string $accepted_quantity
 * @property numeric-string $invoiced_quantity
 * @property numeric-string $returned_quantity
 */
class PurchaseOrderLine extends Model
{
    protected $fillable = [
        'purchase_order_id', 'product_id', 'quantity', 'unit_id', 'factor', 'unit_price', 'tax_rate', 'amount', 'tax',
        'accepted_quantity', 'invoiced_quantity', 'returned_quantity',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4', 'factor' => 'decimal:4', 'unit_price' => 'decimal:4', 'tax_rate' => 'decimal:4',
            'amount' => 'decimal:2', 'tax' => 'decimal:2', 'accepted_quantity' => 'decimal:4', 'invoiced_quantity' => 'decimal:4', 'returned_quantity' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withoutGlobalScopes();
    }

    /**
     * Ordered quantity still not accepted into stock (the backorder).
     *
     * @return numeric-string
     */
    public function outstanding(): string
    {
        return bcsub((string) $this->quantity, (string) $this->accepted_quantity, 4);
    }
}
