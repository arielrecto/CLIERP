<?php

namespace App\Modules\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One month's depreciation of one asset. The unique (asset, period) key makes a monthly run safe to repeat.
 *
 * @property int $id
 * @property int $fixed_asset_id
 * @property Carbon $period
 * @property numeric-string $amount
 * @property string|null $journal_number
 */
class AssetDepreciation extends Model
{
    protected $fillable = ['fixed_asset_id', 'period', 'amount', 'journal_number'];

    protected function casts(): array
    {
        return ['period' => 'date', 'amount' => 'decimal:2'];
    }
}
