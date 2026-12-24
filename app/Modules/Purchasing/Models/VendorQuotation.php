<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Contacts\Models\Contact;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $rfq_id
 * @property int $vendor_id
 * @property string $status
 * @property int|null $lead_time_days
 * @property int|null $payment_term_id
 * @property numeric-string $tax_rate
 * @property string|null $notes
 */
class VendorQuotation extends Model
{
    public const INVITED = 'invited';

    public const RECEIVED = 'received';

    public const AWARDED = 'awarded';

    public const DECLINED = 'declined';

    protected $table = 'vendor_quotations';

    protected $fillable = ['rfq_id', 'vendor_id', 'status', 'lead_time_days', 'payment_term_id', 'tax_rate', 'notes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['tax_rate' => 'decimal:4'];
    }

    /** Whether the vendor has given prices (being declined after someone else won does not make an unanswered invite a quote). */
    public function hasQuoted(): bool
    {
        return $this->status !== self::INVITED && $this->lines->isNotEmpty();
    }

    /** @return BelongsTo<Contact, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'vendor_id');
    }

    /** @return HasMany<VendorQuotationLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(VendorQuotationLine::class);
    }
}
