<?php

namespace App\Modules\Contacts\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $contact_id
 * @property string $type
 * @property string $line1
 * @property string|null $city
 * @property string|null $province
 * @property string|null $postal_code
 */
class ContactAddress extends Model
{
    public const TYPES = ['main', 'invoice', 'delivery'];

    protected $fillable = ['contact_id', 'type', 'line1', 'city', 'province', 'postal_code'];

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }
}
