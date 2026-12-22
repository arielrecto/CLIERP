<?php

namespace App\Modules\Sales\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The person credited with a sale. Linked to an employee record once the Employees module exists; a contact may stand in until then.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property int|null $contact_id
 * @property string|null $territory
 * @property numeric-string $monthly_target
 * @property int|null $commission_plan_id
 * @property bool $is_active
 */
class Salesperson extends Model
{
    use BelongsToCompany;

    protected $table = 'salespeople';

    protected $fillable = ['company_id', 'name', 'contact_id', 'territory', 'monthly_target', 'commission_plan_id', 'is_active'];

    protected function casts(): array
    {
        return ['monthly_target' => 'decimal:2', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<CommissionPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(CommissionPlan::class, 'commission_plan_id')->withoutGlobalScopes();
    }
}
