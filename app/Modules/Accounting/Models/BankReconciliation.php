<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A finished match of one bank account's ledger against a bank statement.
 *
 * @property int $id
 * @property int $company_id
 * @property int $account_id
 * @property Carbon $statement_date
 * @property numeric-string $statement_balance
 * @property int $cleared_count
 */
class BankReconciliation extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'account_id', 'statement_date', 'statement_balance', 'cleared_count', 'created_by'];

    protected function casts(): array
    {
        return ['statement_date' => 'date', 'statement_balance' => 'decimal:2', 'cleared_count' => 'integer'];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return HasMany<ReconciledLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ReconciledLine::class);
    }
}
