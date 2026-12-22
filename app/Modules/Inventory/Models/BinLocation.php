<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $company_id
 * @property int $warehouse_id
 * @property int|null $warehouse_zone_id
 * @property string $aisle
 * @property string $section
 * @property string $level
 * @property string $bin
 * @property string $code
 * @property bool $is_active
 */
class BinLocation extends Model
{
    use BelongsToCompany;

    protected $table = 'bin_locations';

    protected $fillable = ['company_id', 'warehouse_id', 'warehouse_zone_id', 'aisle', 'section', 'level', 'bin', 'code', 'is_active'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<WarehouseZone, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(WarehouseZone::class, 'warehouse_zone_id');
    }

    /** @return HasMany<BinStock, $this> */
    public function stocks(): HasMany
    {
        return $this->hasMany(BinStock::class, 'bin_location_id');
    }
}
