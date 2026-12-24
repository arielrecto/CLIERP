<?php

namespace App\Modules\Sales\Models;

use App\Modules\Foundation\Concerns\Audited;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * The person credited with a sale. May be linked to an employee when the Employees module is installed. The link is a plain id, resolved through EmployeeDirectory, so Sales never reads Employees tables.
 *
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property int|null $contact_id
 * @property int|null $employee_id
 * @property string|null $territory
 * @property numeric-string $monthly_target
 * @property int|null $commission_plan_id
 * @property bool $is_active
 * @property Carbon|null $deleted_at
 */
class Salesperson extends Model
{
    use Audited, BelongsToCompany, SoftDeletes;

    protected $table = 'salespeople';

    protected $fillable = ['company_id', 'name', 'contact_id', 'employee_id', 'territory', 'monthly_target', 'commission_plan_id', 'is_active'];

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
