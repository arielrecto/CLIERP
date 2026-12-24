<?php

namespace App\Modules\Employees\Models;

use App\Modules\Foundation\Concerns\Audited;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string|null $division
 * @property int|null $manager_id
 * @property int $open_positions
 * @property string|null $responsibilities
 * @property bool $is_active
 * @property Carbon|null $deleted_at
 */
class Department extends Model
{
    use Audited, BelongsToCompany, SoftDeletes;

    protected $fillable = ['company_id', 'name', 'division', 'manager_id', 'open_positions', 'responsibilities', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'manager_id')->withoutGlobalScopes();
    }

    /** @return HasMany<Employee, $this> */
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class)->withoutGlobalScopes();
    }
}
