<?php

namespace App\Modules\Logistics\Models;

use App\Modules\Foundation\Concerns\Audited;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $plate
 * @property string $description
 * @property string|null $vehicle_type
 * @property numeric-string|null $capacity_kg
 * @property string|null $driver
 * @property string $status
 * @property int $odometer_km
 * @property Carbon|null $next_service_date
 * @property string|null $service_note
 * @property bool $is_active
 * @property Carbon|null $deleted_at
 */
class Vehicle extends Model
{
    use Audited, BelongsToCompany, SoftDeletes;

    public const AVAILABLE = 'available';

    public const ON_TRIP = 'on_trip';

    public const MAINTENANCE = 'maintenance';

    public const STATUSES = [self::AVAILABLE, self::ON_TRIP, self::MAINTENANCE];

    protected $fillable = ['company_id', 'plate', 'description', 'vehicle_type', 'capacity_kg', 'driver', 'status', 'odometer_km', 'next_service_date', 'service_note', 'is_active'];

    protected function casts(): array
    {
        return ['capacity_kg' => 'decimal:2', 'next_service_date' => 'date', 'is_active' => 'boolean', 'odometer_km' => 'integer'];
    }

    /** @return HasMany<Delivery, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }
}
