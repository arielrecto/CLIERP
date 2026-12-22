<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Money paid to a vendor against one or more invoices (a payment voucher).
 *
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $vendor_id
 * @property Carbon $payment_date
 * @property int|null $payment_method_id
 * @property string $account_code
 * @property string|null $reference
 * @property numeric-string $amount
 * @property string|null $journal_number
 */
class VendorPayment extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'number', 'vendor_id', 'payment_date', 'payment_method_id', 'account_code', 'reference', 'amount', 'journal_number', 'created_by'];

    protected function casts(): array
    {
        return ['payment_date' => 'date', 'amount' => 'decimal:2'];
    }

    /** @return BelongsTo<Contact, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'vendor_id')->withoutGlobalScopes();
    }

    /** @return HasMany<VendorPaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(VendorPaymentAllocation::class);
    }
}
