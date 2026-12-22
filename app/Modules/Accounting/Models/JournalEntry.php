<?php

namespace App\Modules\Accounting\Models;

use App\Models\User;
use App\Modules\Foundation\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A posted journal. Entries are never edited or deleted: a mistake is fixed by a reversing entry.
 * The only column that may change afterwards is reversed_by_id, which marks the entry as reversed.
 *
 * @property int $id
 * @property int $company_id
 * @property string $number
 * @property Carbon $entry_date
 * @property string $memo
 * @property string $source
 * @property int|null $reverses_id
 * @property int|null $reversed_by_id
 */
class JournalEntry extends Model
{
    use BelongsToCompany;

    protected $fillable = ['company_id', 'number', 'entry_date', 'memo', 'source', 'idempotency_key', 'reverses_id', 'posted_by'];

    protected function casts(): array
    {
        return ['entry_date' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $entry) {
            if (array_diff(array_keys($entry->getDirty()), ['reversed_by_id', 'updated_at']) !== []) {
                throw new LogicException('A posted journal cannot be edited. Reverse it instead.');
            }
        });
        static::deleting(fn () => throw new LogicException('A posted journal cannot be deleted. Reverse it instead.'));
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function reversal(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_by_id');
    }
}
