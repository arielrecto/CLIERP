<?php

namespace App\Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An invoice (positive) or credit note (negative) counted into a commission. Each counts once, ever.
 *
 * @property int $id
 * @property int $commission_id
 * @property int|null $sales_invoice_id
 * @property int|null $credit_note_id
 * @property numeric-string $net_sales
 * @property numeric-string $units
 */
class CommissionLine extends Model
{
    protected $fillable = ['commission_id', 'sales_invoice_id', 'credit_note_id', 'net_sales', 'units'];

    protected function casts(): array
    {
        return ['net_sales' => 'decimal:2', 'units' => 'decimal:4'];
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<CreditNote, $this> */
    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class)->withoutGlobalScopes();
    }
}
