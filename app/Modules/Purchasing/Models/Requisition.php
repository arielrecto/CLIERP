<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Foundation\Concerns\Audited;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property int|null $department_id
 * @property string $department
 * @property int|null $requested_by
 * @property Carbon|null $need_by
 * @property string $status
 * @property numeric-string $total
 * @property string|null $notes
 * @property string|null $decision_note
 * @property Carbon|null $deleted_at
 */
class Requisition extends Model
{
    use Audited, BelongsToCompany, SoftDeletes;

    public const DRAFT = 'draft';

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CONVERTED = 'converted';

    protected $table = 'purchase_requisitions';

    protected $fillable = ['company_id', 'number', 'department', 'department_id', 'requested_by', 'need_by', 'status', 'total', 'notes', 'decided_by', 'decided_at', 'decision_note'];

    protected function casts(): array
    {
        return ['need_by' => 'date', 'decided_at' => 'datetime', 'total' => 'decimal:2'];
    }

    /** @return HasMany<RequisitionLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(RequisitionLine::class, 'purchase_requisition_id')->orderBy('id');
    }
}
