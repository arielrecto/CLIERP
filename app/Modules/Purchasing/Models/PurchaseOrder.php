<?php

namespace App\Modules\Purchasing\Models;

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
 * @property int $vendor_id
 * @property int|null $requisition_id
 * @property int|null $payment_term_id
 * @property Carbon $order_date
 * @property Carbon|null $expected_date
 * @property string $status
 * @property numeric-string $subtotal
 * @property numeric-string $tax_total
 * @property numeric-string $total
 * @property string|null $notes
 * @property string|null $decision_note
 * @property int|null $created_by
 * @property Carbon|null $deleted_at
 */
class PurchaseOrder extends Model
{
    use Audited, BelongsToCompany, SoftDeletes;

    public const DRAFT = 'draft';

    public const FOR_APPROVAL = 'for_approval';

    public const APPROVED = 'approved';

    public const PARTIALLY_RECEIVED = 'partially_received';

    public const RECEIVED = 'received';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'company_id', 'number', 'vendor_id', 'requisition_id', 'payment_term_id', 'order_date', 'expected_date', 'status',
        'subtotal', 'tax_total', 'total', 'notes', 'created_by', 'decided_by', 'decided_at', 'decision_note',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date', 'expected_date' => 'date', 'decided_at' => 'datetime',
            'subtotal' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2',
        ];
    }

    /** @return HasMany<PurchaseOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('id');
    }

    /** @return BelongsTo<Contact, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'vendor_id')->withoutGlobalScopes();
    }

    /** True while goods can still be received against it. */
    public function isReceivable(): bool
    {
        return in_array($this->status, [self::APPROVED, self::PARTIALLY_RECEIVED], true);
    }
}
