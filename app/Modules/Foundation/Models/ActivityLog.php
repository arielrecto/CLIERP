<?php

namespace App\Modules\Foundation\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only audit trail: rows are never edited or deleted.
 *
 * @property int $id
 * @property string $event
 * @property string $description
 * @property string|null $ip
 * @property array<string, mixed>|null $properties
 * @property Carbon $created_at
 */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['company_id', 'user_id', 'event', 'subject_type', 'subject_id', 'description', 'properties', 'ip'];

    protected function casts(): array
    {
        return ['properties' => 'array', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Activity log entries cannot be edited.'));
        static::deleting(fn () => throw new LogicException('Activity log entries cannot be deleted.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The field changes a record.changed entry carries; older entries carry none.
     *
     * @return list<array{label: string, from: string|null, to: string|null}>
     */
    public function changeList(): array
    {
        $list = [];
        foreach (is_array($this->properties['changes'] ?? null) ? $this->properties['changes'] : [] as $c) {
            if (is_array($c) && is_string($c['label'] ?? null)) {
                $list[] = ['label' => $c['label'], 'from' => is_string($c['from'] ?? null) ? $c['from'] : null, 'to' => is_string($c['to'] ?? null) ? $c['to'] : null];
            }
        }

        return $list;
    }
}
