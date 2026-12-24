<?php

namespace App\Modules\Foundation\Services;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * "Reset to draft" or "Reopen" in a record's ⋮ menu, for a document that moved on (sent, approved, closed,
 * cancelled, rejected) and has to change after all. Each module registers its own types: which records it
 * applies to, why one cannot be reopened (something already happened downstream), and how to undo the step.
 */
final class Reopenings
{
    /** @var array<string, array{label: string, applies: Closure(Model): bool, blocker: Closure(Model): ?string, reopen: Closure(Model, User): void}> */
    private array $types = [];

    public function __construct(private ActivityLogger $log) {}

    /**
     * @param  Closure(Model): bool  $applies  whether the record is past its draft (or open) state at all
     * @param  Closure(Model): ?string  $blocker  why it cannot go back, or null when it can
     * @param  Closure(Model, User): void  $reopen  puts it back to draft (or open), undoing what that step did
     */
    public function register(string $alias, string $label, Closure $applies, Closure $blocker, Closure $reopen): void
    {
        $this->types[$alias] = ['label' => $label, 'applies' => $applies, 'blocker' => $blocker, 'reopen' => $reopen];
    }

    /** @return array{label: string, allowed: bool, reason: ?string}|null null when the record has nothing to reopen */
    public function option(string $alias, Model $record): ?array
    {
        $type = $this->types[$alias] ?? null;
        if ($type === null || ! ($type['applies'])($record)) {
            return null;
        }
        $reason = ($type['blocker'])($record);

        return ['label' => $type['label'], 'allowed' => $reason === null, 'reason' => $reason];
    }

    public function reopen(string $alias, Model $record, User $user): void
    {
        $option = $this->option($alias, $record);
        if ($option === null || ! $option['allowed']) {
            throw new PostingException($option['reason'] ?? 'This record has nothing to reopen.');
        }
        $type = $this->types[$alias];
        $name = $record->getAttribute('number') ?? $record->getAttribute('name');

        DB::transaction(function () use ($type, $record, $user, $alias, $name, $option) {
            ($type['reopen'])($record, $user);
            $this->log->log("{$alias}.reopened", $option['label'].': '.(is_scalar($name) ? (string) $name : 'record'), $record, userId: $user->id);
        });
    }
}
