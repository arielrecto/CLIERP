<?php

namespace App\Modules\Sales\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One salesperson's commission for a month. Draft until the sales manager approves it, then paid out.
 *
 * @property int $id
 * @property int $company_id
 * @property int $salesperson_id
 * @property Carbon $month
 * @property numeric-string $net_sales
 * @property numeric-string $units
 * @property numeric-string $amount
 * @property string $status
 * @property string|null $journal_number
 * @property Carbon|null $paid_on
 */
class Commission extends Model
{
    use BelongsToCompany;

    public const DRAFT = 'draft';

    public const APPROVED = 'approved';

    public const PAID = 'paid';

    protected $fillable = ['company_id', 'salesperson_id', 'month', 'net_sales', 'units', 'amount', 'status', 'journal_number', 'approved_by', 'approved_at', 'paid_on'];

    protected function casts(): array
    {
        return ['month' => 'date', 'net_sales' => 'decimal:2', 'units' => 'decimal:4', 'amount' => 'decimal:2', 'approved_at' => 'datetime', 'paid_on' => 'date'];
    }

    /** @return BelongsTo<Salesperson, $this> */
    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(Salesperson::class);
    }

    /** @return HasMany<CommissionLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(CommissionLine::class);
    }
}
