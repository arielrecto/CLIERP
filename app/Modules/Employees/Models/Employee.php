<?php

namespace App\Modules\Employees\Models;

use App\Modules\Foundation\Concerns\Audited;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use App\Modules\Foundation\Concerns\HasFiles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $code
 * @property string $name
 * @property int|null $department_id
 * @property string|null $job_title
 * @property string $employment_type
 * @property string $status
 * @property int|null $manager_id
 * @property CarbonImmutable $hired_on
 * @property CarbonImmutable|null $separated_on
 * @property string|null $work_location
 * @property string|null $email
 * @property string|null $phone
 * @property list<string>|null $tags
 * @property int|null $user_id
 * @property int|null $contact_id
 * @property CarbonImmutable|null $birth_date
 * @property string|null $civil_status
 * @property string|null $address
 * @property string|null $emergency_name
 * @property string|null $emergency_relation
 * @property string|null $emergency_phone
 * @property numeric-string $monthly_wage
 * @property string|null $tin
 * @property string|null $sss_no
 * @property string|null $philhealth_no
 * @property string|null $pagibig_no
 * @property string|null $bank_account
 * @property-read Department|null $department
 * @property-read Employee|null $manager
 * @property Carbon|null $deleted_at
 */
class Employee extends Model
{
    use Audited, BelongsToCompany, HasFiles, SoftDeletes;

    public const TYPES = ['regular', 'probationary', 'contractual', 'project'];

    public const STATUSES = ['active', 'on_leave', 'resigned'];

    public const CIVIL = ['single', 'married', 'widowed', 'separated'];

    protected $fillable = [
        'company_id', 'code', 'name', 'department_id', 'job_title', 'employment_type', 'status', 'manager_id', 'hired_on', 'separated_on',
        'work_location', 'email', 'phone', 'tags', 'user_id', 'contact_id', 'birth_date', 'civil_status', 'address', 'emergency_name', 'emergency_relation',
        'emergency_phone', 'monthly_wage', 'tin', 'sss_no', 'philhealth_no', 'pagibig_no', 'bank_account',
    ];

    protected function casts(): array
    {
        return ['hired_on' => 'immutable_date', 'separated_on' => 'immutable_date', 'birth_date' => 'immutable_date', 'tags' => 'array', 'monthly_wage' => 'decimal:2'];
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Employee, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id')->withoutGlobalScopes();
    }

    /** @return HasMany<EmployeeEntry, $this> */
    public function entries(): HasMany
    {
        return $this->hasMany(EmployeeEntry::class)->withoutGlobalScopes()->orderByDesc('period')->orderBy('id');
    }
}
