<?php

namespace App\Modules\Sales\Models;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Money received from a customer. Cash and checks sit in "to deposit" until they are banked.
 *
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $contact_id
 * @property Carbon $receipt_date
 * @property int|null $payment_method_id
 * @property string $account_code
 * @property string|null $reference
 * @property numeric-string $amount
 * @property string $status
 * @property Carbon|null $deposited_on
 * @property string|null $journal_number
 */
class Receipt extends Model
{
    use BelongsToCompany;

    public const TO_DEPOSIT = 'to_deposit';

    public const DEPOSITED = 'deposited';

    public const BANKED = 'banked';

    /** Where cash and checks wait until they are deposited. */
    public const UNDEPOSITED = '11120';

    protected $fillable = ['company_id', 'number', 'contact_id', 'receipt_date', 'payment_method_id', 'account_code', 'reference', 'amount', 'status', 'deposited_on', 'journal_number', 'created_by'];

    protected function casts(): array
    {
        return ['receipt_date' => 'date', 'deposited_on' => 'date', 'amount' => 'decimal:2'];
    }

    /** @return BelongsTo<Contact, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /** @return HasMany<ReceiptAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(ReceiptAllocation::class);
    }
}
