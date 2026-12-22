<?php

namespace App\Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_order_line_id
 * @property numeric-string $quantity
 * @property numeric-string $unit_price
 * @property numeric-string $tax_rate
 * @property numeric-string $amount
 * @property numeric-string $tax
 */
class PurchaseInvoiceLine extends Model
{
    protected $fillable = ['purchase_invoice_id', 'purchase_order_line_id', 'quantity', 'unit_price', 'tax_rate', 'amount', 'tax'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_price' => 'decimal:4', 'tax_rate' => 'decimal:4', 'amount' => 'decimal:2', 'tax' => 'decimal:2'];
    }

    /** @return BelongsTo<PurchaseOrderLine, $this> */
    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderLine::class, 'purchase_order_line_id');
    }
}
