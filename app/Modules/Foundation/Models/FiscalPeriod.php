<?php

namespace App\Modules\Foundation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $company_id
 * @property int $year
 * @property int $number
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property string $status
 */
class FiscalPeriod extends Model
{
    public const OPEN = 'open';

    public const CLOSED = 'closed';

    public const LOCKED = 'locked';

    protected $fillable = ['company_id', 'year', 'number', 'starts_on', 'ends_on', 'status'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
