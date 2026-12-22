<?php

namespace App\Modules\Sales\Models;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What Sales adds to a customer contact: its type, and whether credit is on hold.
 *
 * @property int $id
 * @property int $contact_id
 * @property string $customer_type
 * @property bool $credit_hold
 * @property string|null $hold_reason
 */
class CustomerProfile extends Model
{
    use BelongsToCompany;

    public const TYPES = ['trade', 'member', 'walk_in'];

    protected $fillable = ['company_id', 'contact_id', 'customer_type', 'credit_hold', 'hold_reason'];

    protected function casts(): array
    {
        return ['credit_hold' => 'boolean'];
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
