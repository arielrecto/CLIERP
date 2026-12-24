<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Concerns\Audited;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $vendor_invoice_no
 * @property int $vendor_id
 * @property int $purchase_order_id
 * @property Carbon $invoice_date
 * @property Carbon|null $due_date
 * @property string $status
 * @property numeric-string $subtotal
 * @property numeric-string $vat
 * @property numeric-string $total
 * @property numeric-string $ewt_rate
 * @property numeric-string $ewt_amount
 * @property numeric-string $net_payable
 * @property numeric-string $paid_amount
 * @property list<string>|null $match_issues
 * @property string|null $journal_number
 */
class PurchaseInvoice extends Model
{
    use Audited, BelongsToCompany;

    public const POSTED = 'posted';

    public const ON_HOLD = 'on_hold';

    protected $fillable = [
        'company_id', 'vendor_invoice_no', 'vendor_id', 'purchase_order_id', 'invoice_date', 'due_date', 'status', 'subtotal', 'vat',
        'total', 'ewt_rate', 'ewt_amount', 'net_payable', 'paid_amount', 'match_issues', 'journal_number', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'invoice_date' => 'date', 'due_date' => 'date', 'match_issues' => 'array', 'subtotal' => 'decimal:2', 'vat' => 'decimal:2',
            'total' => 'decimal:2', 'ewt_rate' => 'decimal:4', 'ewt_amount' => 'decimal:2', 'net_payable' => 'decimal:2', 'paid_amount' => 'decimal:2',
        ];
    }

    /**
     * What we still owe the vendor on this invoice (net of withholding already taken).
     *
     * @return numeric-string
     */
    public function balance(): string
    {
        return bcsub((string) $this->net_payable, (string) $this->paid_amount, 2);
    }

    /** @return HasMany<PurchaseInvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseInvoiceLine::class)->orderBy('id');
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id')->withoutGlobalScopes();
    }

    /** @return BelongsTo<Contact, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'vendor_id')->withoutGlobalScopes();
    }
}
