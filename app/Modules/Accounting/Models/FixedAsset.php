<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property string $name
 * @property int $asset_category_id
 * @property Carbon $purchase_date
 * @property numeric-string $cost
 * @property numeric-string $salvage_value
 * @property int|null $life_months
 * @property numeric-string $accumulated
 * @property string $status
 * @property string|null $serial_no
 * @property string|null $acquisition_journal
 */
class FixedAsset extends Model
{
    use BelongsToCompany;

    public const ACTIVE = 'active';

    public const FULLY_DEPRECIATED = 'fully_depreciated';

    protected $fillable = ['company_id', 'number', 'name', 'asset_category_id', 'purchase_date', 'cost', 'salvage_value', 'life_months', 'accumulated', 'status', 'serial_no', 'acquisition_journal', 'created_by'];

    protected function casts(): array
    {
        return ['purchase_date' => 'date', 'cost' => 'decimal:2', 'salvage_value' => 'decimal:2', 'accumulated' => 'decimal:2', 'life_months' => 'integer'];
    }

    /**
     * Cost less what has been depreciated so far.
     *
     * @return numeric-string
     */
    public function bookValue(): string
    {
        return bcsub((string) $this->cost, (string) $this->accumulated, 2);
    }

    /** @return BelongsTo<AssetCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(AssetCategory::class, 'asset_category_id');
    }

    /** @return HasMany<AssetDepreciation, $this> */
    public function depreciations(): HasMany
    {
        return $this->hasMany(AssetDepreciation::class);
    }
}
