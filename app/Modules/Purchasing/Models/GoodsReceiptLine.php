<?php

namespace App\Modules\Purchasing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_order_line_id
 * @property numeric-string $received_quantity
 * @property numeric-string $accepted_quantity
 * @property numeric-string $rejected_quantity
 * @property string|null $reject_reason
 */
class GoodsReceiptLine extends Model
{
    protected $fillable = ['goods_receipt_id', 'purchase_order_line_id', 'received_quantity', 'accepted_quantity', 'rejected_quantity', 'reject_reason'];

    protected function casts(): array
    {
        return ['received_quantity' => 'decimal:4', 'accepted_quantity' => 'decimal:4', 'rejected_quantity' => 'decimal:4'];
    }

    /** @return BelongsTo<PurchaseOrderLine, $this> */
    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderLine::class, 'purchase_order_line_id');
    }
}
