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
 * @property string $number
 * @property int $vendor_id
 * @property int $purchase_order_id
 * @property int|null $warehouse_id
 * @property Carbon $return_date
 * @property string $reason
 * @property string $status
 * @property string|null $debit_memo_number
 * @property string|null $journal_number
 * @property numeric-string $amount
 * @property numeric-string $vat
 * @property string|null $decision_note
 */
class VendorReturn extends Model
{
    use Audited, BelongsToCompany;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    protected $fillable = [
        'company_id', 'number', 'vendor_id', 'purchase_order_id', 'warehouse_id', 'return_date', 'reason', 'status', 'debit_memo_number',
        'journal_number', 'amount', 'vat', 'created_by', 'decided_by', 'decided_at', 'decision_note',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['return_date' => 'date', 'decided_at' => 'datetime', 'amount' => 'decimal:2', 'vat' => 'decimal:2'];
    }

    /** @return BelongsTo<Contact, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'vendor_id');
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id')->withoutGlobalScopes();
    }

    /** @return HasMany<VendorReturnLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(VendorReturnLine::class)->orderBy('id');
    }
}
