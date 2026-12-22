<?php

namespace App\Modules\Foundation\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string $direction
 * @property string|null $account_code
 * @property bool $is_active
 */
class PaymentMethod extends Model
{
    use BelongsToCompany;

    public const DIRECTIONS = ['receive', 'both'];

    /** account_code names the ledger account the method posts to; it is a plain code so this works without Accounting. */
    protected $fillable = ['company_id', 'name', 'direction', 'account_code', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
