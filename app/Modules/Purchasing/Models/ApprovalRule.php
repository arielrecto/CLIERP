<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * One rung of the approval ladder. A document up to `up_to` needs `permission`; null means no limit.
 *
 * @property int $id
 * @property int $company_id
 * @property string $label
 * @property numeric-string|null $up_to
 * @property string $permission
 */
class ApprovalRule extends Model
{
    use BelongsToCompany;

    protected $table = 'purchase_approval_rules';

    protected $fillable = ['company_id', 'label', 'up_to', 'permission'];

    protected function casts(): array
    {
        return ['up_to' => 'decimal:2'];
    }
}
