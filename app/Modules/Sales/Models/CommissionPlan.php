<?php

namespace App\Modules\Sales\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * How a salesperson's commission is worked out each month.
 * flat: rate on net sales. tiered: rate up to the monthly target, over-target rate on the part beyond it.
 * bonus: rate on net sales plus a fixed bonus once the target is met. per_unit: an amount for each unit sold.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string $kind
 * @property numeric-string $rate
 * @property numeric-string|null $over_target_rate
 * @property numeric-string|null $bonus
 * @property numeric-string|null $per_unit
 * @property bool $is_active
 */
class CommissionPlan extends Model
{
    use BelongsToCompany;

    public const KINDS = ['flat', 'tiered', 'bonus', 'per_unit'];

    protected $fillable = ['company_id', 'name', 'kind', 'rate', 'over_target_rate', 'bonus', 'per_unit', 'is_active'];

    protected function casts(): array
    {
        return ['rate' => 'decimal:4', 'over_target_rate' => 'decimal:4', 'bonus' => 'decimal:2', 'per_unit' => 'decimal:2', 'is_active' => 'boolean'];
    }
}
