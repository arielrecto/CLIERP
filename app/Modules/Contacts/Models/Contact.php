<?php

namespace App\Modules\Contacts\Models;

use App\Modules\Foundation\Concerns\Audited;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use App\Modules\Foundation\Concerns\HasFiles;
use App\Modules\Foundation\Models\PaymentMethod;
use App\Modules\Foundation\Models\PaymentTerm;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One address book entry. A single contact can be customer, vendor and member at once.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property string $kind
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $tin
 * @property bool $is_customer
 * @property bool $is_vendor
 * @property bool $is_member
 * @property int|null $payment_term_id
 * @property int|null $payment_method_id
 * @property string $credit_limit
 * @property string|null $withholding_atc
 * @property bool $is_active
 * @property Carbon|null $deleted_at
 */
class Contact extends Model
{
    use Audited, BelongsToCompany, HasFiles, SoftDeletes;

    public const KINDS = ['company', 'person'];

    protected $fillable = [
        'company_id', 'parent_id', 'name', 'kind', 'email', 'phone', 'tin', 'is_customer', 'is_vendor', 'is_member',
        'payment_term_id', 'payment_method_id', 'credit_limit', 'withholding_atc', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_customer' => 'boolean', 'is_vendor' => 'boolean', 'is_member' => 'boolean', 'is_active' => 'boolean', 'credit_limit' => 'decimal:2'];
    }

    /** @return BelongsTo<Contact, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<Contact, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<ContactAddress, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(ContactAddress::class);
    }

    /** @return BelongsTo<PaymentTerm, $this> */
    public function paymentTerm(): BelongsTo
    {
        return $this->belongsTo(PaymentTerm::class);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * The address to print on a document of this type: the contact's own address of that type,
     * else its main address, else (for a person with no address) the parent company's.
     */
    public function addressFor(string $type): ?ContactAddress
    {
        $own = $this->addresses->firstWhere('type', $type) ?? $this->addresses->firstWhere('type', 'main');
        if ($own) {
            return $own;
        }

        return $this->parent?->addressFor($type);
    }
}
