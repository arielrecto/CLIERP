<?php

namespace App\Modules\Employees\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * One line on a profile: a job held, a school, a skill or a certificate.
 *
 * @property int $id
 * @property int $company_id
 * @property int $employee_id
 * @property string $kind
 * @property string $title
 * @property string|null $organization
 * @property string|null $period
 * @property string|null $detail
 * @property int|null $level
 */
class EmployeeEntry extends Model
{
    use BelongsToCompany;

    public const KINDS = ['experience', 'education', 'skill', 'certification'];

    protected $fillable = ['company_id', 'employee_id', 'kind', 'title', 'organization', 'period', 'detail', 'level'];
}
