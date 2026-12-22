<?php

namespace App\Modules\Sales\Models;

use App\Modules\Products\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $sales_invoice_id
 * @property int|null $sales_order_line_id
 * @property int $product_id
 * @property numeric-string $quantity
 * @property numeric-string $unit_price
 * @property numeric-string $tax_rate
 * @property numeric-string $amount
 * @property numeric-string $tax
 * @property numeric-string $credited_quantity
 */
class SalesInvoiceLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['sales_invoice_id', 'sales_order_line_id', 'product_id', 'quantity', 'unit_price', 'tax_rate', 'amount', 'tax', 'credited_quantity'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_price' => 'decimal:4', 'tax_rate' => 'decimal:4', 'amount' => 'decimal:2', 'tax' => 'decimal:2', 'credited_quantity' => 'decimal:4'];
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
