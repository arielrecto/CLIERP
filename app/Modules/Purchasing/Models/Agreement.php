<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Concerns\Audited;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use App\Modules\Products\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int $vendor_id
 * @property int|null $product_id
 * @property string $type
 * @property numeric-string|null $base_price
 * @property array<string, mixed> $rule
 * @property Carbon $valid_from
 * @property Carbon $valid_to
 * @property bool $is_active
 * @property string|null $notes
 * @property Carbon|null $deleted_at
 */
class Agreement extends Model
{
    use Audited, BelongsToCompany, SoftDeletes;

    protected $table = 'purchase_agreements';

    protected $fillable = ['company_id', 'number', 'vendor_id', 'product_id', 'type', 'base_price', 'rule', 'valid_from', 'valid_to', 'is_active', 'notes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['rule' => 'array', 'valid_from' => 'date', 'valid_to' => 'date', 'is_active' => 'boolean', 'base_price' => 'decimal:4'];
    }

    /** @return BelongsTo<Contact, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'vendor_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
