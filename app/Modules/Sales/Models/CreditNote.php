<?php

namespace App\Modules\Sales\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $sales_invoice_id
 * @property Carbon $note_date
 * @property string $reason
 * @property numeric-string $subtotal
 * @property numeric-string $tax_total
 * @property numeric-string $total
 * @property string|null $journal_number
 */
class CreditNote extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'number', 'sales_invoice_id', 'note_date', 'reason', 'subtotal', 'tax_total', 'total', 'journal_number', 'created_by'];

    protected function casts(): array
    {
        return ['note_date' => 'date', 'subtotal' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2'];
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    /** @return HasMany<CreditNoteLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(CreditNoteLine::class);
    }
}
