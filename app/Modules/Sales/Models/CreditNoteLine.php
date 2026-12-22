<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $credit_note_id
 * @property int $sales_invoice_line_id
 * @property numeric-string $quantity
 * @property numeric-string $amount
 * @property numeric-string $tax
 */
class CreditNoteLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['credit_note_id', 'sales_invoice_line_id', 'quantity', 'amount', 'tax'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'amount' => 'decimal:2', 'tax' => 'decimal:2'];
    }

    /** @return BelongsTo<SalesInvoiceLine, $this> */
    public function invoiceLine(): BelongsTo
    {
        return $this->belongsTo(SalesInvoiceLine::class, 'sales_invoice_line_id');
    }
}
