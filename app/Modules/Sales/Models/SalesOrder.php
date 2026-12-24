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
 * @property int|null $salesperson_id
 * @property int|null $quotation_id
 * @property Carbon $order_date
 * @property Carbon|null $delivery_date
 * @property int|null $warehouse_id
 * @property string $status
 * @property string|null $delivery_address
 * @property numeric-string $subtotal
 * @property numeric-string $tax_total
 * @property numeric-string $total
 * @property string|null $notes
 * @property Carbon|null $deleted_at
 */
class SalesOrder extends Model
{
    use Audited, BelongsToCompany, SoftDeletes;

    public const DRAFT = 'draft';

    public const APPROVED = 'approved';

    public const PARTIALLY_DELIVERED = 'partially_delivered';

    public const DELIVERED = 'delivered';

    public const CANCELLED = 'cancelled';

    /** Orders that hold stock and credit: approved and not yet fully delivered. */
    public const OPEN = [self::APPROVED, self::PARTIALLY_DELIVERED];

    protected $fillable = [
        'company_id', 'number', 'contact_id', 'salesperson_id', 'quotation_id', 'order_date', 'delivery_date', 'warehouse_id', 'status', 'delivery_address',
        'subtotal', 'tax_total', 'total', 'notes', 'created_by', 'approved_by', 'approved_at',
    ];

    protected function casts(): array
    {
        return ['order_date' => 'date', 'delivery_date' => 'date', 'approved_at' => 'datetime', 'subtotal' => 'decimal:2', 'tax_total' => 'decimal:2', 'total' => 'decimal:2'];
    }

    /** @return BelongsTo<Contact, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /** @return HasMany<SalesOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SalesOrderLine::class);
    }
}
