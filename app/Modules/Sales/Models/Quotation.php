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
 * @property Carbon $quote_date
 * @property Carbon $valid_until
 * @property string $status
 * @property numeric-string $subtotal
 * @property numeric-string $tax_total
 * @property numeric-string $total
 * @property string|null $notes
 * @property Carbon|null $deleted_at
 */
class Quotation extends Model
{
    use Audited, BelongsToCompany, SoftDeletes;

    public const DRAFT = 'draft';

    public const SENT = 'sent';

    public const ACCEPTED = 'accepted';

    public const DECLINED = 'declined';

    public const CONVERTED = 'converted';

    protected $fillable = ['company_id', 'number', 'contact_id', 'quote_date', 'valid_until', 'status', 'subtotal', 'tax_total', 'total', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['quote_date' => 'date', 'valid_until' => 'date', 'subtotal' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2'];
    }

    /** @return BelongsTo<Contact, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /** @return HasMany<QuotationLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(QuotationLine::class);
    }
}
