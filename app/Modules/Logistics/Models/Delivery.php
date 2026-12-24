<?php

namespace App\Modules\Logistics\Models;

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
 * @property string $status
 * @property string $customer_name
 * @property string $address
 * @property string|null $phone
 * @property string|null $reference
 * @property string|null $source_type
 * @property int|null $source_id
 * @property int $warehouse_id
 * @property int|null $vehicle_id
 * @property string|null $driver
 * @property Carbon $scheduled_for
 * @property string|null $scheduled_time
 * @property numeric-string|null $weight_kg
 * @property string|null $notes
 * @property string|null $failure_reason
 * @property Carbon|null $delivered_at
 * @property Carbon|null $deleted_at
 */
class Delivery extends Model
{
    use Audited, BelongsToCompany, SoftDeletes;

    public const DRAFT = 'draft';

    public const READY = 'ready';

    public const LOADING = 'loading';

    public const IN_TRANSIT = 'in_transit';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const FROM_SALES_ORDER = 'sales_order';

    /** Statuses in which the goods are promised to this delivery and cannot be sold elsewhere. */
    public const RESERVING = [self::READY, self::LOADING, self::IN_TRANSIT];

    protected $fillable = [
        'company_id', 'number', 'status', 'customer_name', 'address', 'phone', 'reference', 'source_type', 'source_id', 'warehouse_id',
        'vehicle_id', 'driver', 'scheduled_for', 'scheduled_time', 'weight_kg', 'notes', 'failure_reason', 'delivered_at', 'created_by',
    ];

    protected function casts(): array
    {
        return ['scheduled_for' => 'date', 'delivered_at' => 'datetime', 'weight_kg' => 'decimal:2'];
    }

    /** @return HasMany<DeliveryLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(DeliveryLine::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
