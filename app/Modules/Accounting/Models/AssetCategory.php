<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Which ledger accounts a kind of asset uses. Land is not depreciated, so it has no accumulated or expense account.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string $asset_account
 * @property string|null $accumulated_account
 * @property string|null $expense_account
 * @property int|null $life_months
 * @property bool $depreciable
 * @property bool $is_active
 */
class AssetCategory extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'name', 'asset_account', 'accumulated_account', 'expense_account', 'life_months', 'depreciable', 'is_active'];

    protected function casts(): array
    {
        return ['depreciable' => 'boolean', 'is_active' => 'boolean', 'life_months' => 'integer'];
    }
}
