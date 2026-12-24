<?php

namespace App\Modules\Sales\Models;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Concerns\Audited;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $contact_id
 * @property int|null $salesperson_id
 * @property int|null $sales_order_id
 * @property Carbon $invoice_date
 * @property Carbon $due_date
 * @property string $status
 * @property numeric-string $subtotal
 * @property numeric-string $tax_total
 * @property numeric-string $total
 * @property numeric-string $paid_amount
 * @property numeric-string $credited_amount
 * @property string|null $journal_number
 * @property string|null $notes
 * @property Carbon|null $deleted_at
 */
class SalesInvoice extends Model
{
    use Audited, BelongsToCompany, SoftDeletes;

    public const DRAFT = 'draft';

    public const POSTED = 'posted';

    protected $fillable = [
        'company_id', 'number', 'contact_id', 'salesperson_id', 'sales_order_id', 'invoice_date', 'due_date', 'status', 'subtotal', 'tax_total', 'total',
        'paid_amount', 'credited_amount', 'journal_number', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date', 'due_date' => 'date', 'subtotal' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2',
            'paid_amount' => 'decimal:2', 'credited_amount' => 'decimal:2',
        ];
    }

    /**
     * What the customer still owes on this invoice.
     *
     * @return numeric-string
     */
    public function balance(): string
    {
        return bcsub(bcsub((string) $this->total, (string) $this->paid_amount, 2), (string) $this->credited_amount, 2);
    }

    /** @return BelongsTo<Contact, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    /** @return HasMany<SalesInvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SalesInvoiceLine::class);
    }
}
