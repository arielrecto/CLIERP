<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $company_id
 * @property int $journal_entry_id
 * @property Carbon $entry_date
 * @property int $account_id
 * @property numeric-string $debit
 * @property numeric-string $credit
 * @property string|null $memo
 */
class JournalLine extends Model
{
    use BelongsToCompany;

    protected $fillable = ['journal_entry_id', 'company_id', 'account_id', 'entry_date', 'debit', 'credit', 'memo'];

    protected function casts(): array
    {
        return ['entry_date' => 'date', 'debit' => 'decimal:2', 'credit' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Posted journal lines cannot be edited.'));
        static::deleting(fn () => throw new LogicException('Posted journal lines cannot be deleted.'));
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /** @return HasOne<ReconciledLine, $this> */
    public function reconciled(): HasOne
    {
        return $this->hasOne(ReconciledLine::class);
    }
}
