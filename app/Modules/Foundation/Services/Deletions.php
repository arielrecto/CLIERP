<?php

namespace App\Modules\Foundation\Services;

use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Whether a record may be deleted, and deleting it, for every record type by its alias. Nothing is erased: a deleted
 * record is archived (soft-deleted), so it leaves lists and pickers but stays on file with its history and files. Each module says which of
 * its own types can go and on what rule (allow), which never can and why (never), and which of another module's
 * records it still points at (usedBy), since a link across modules has no foreign key to stop the delete.
 * Links inside one database the foreign keys guard: a trial delete that is rolled back finds them.
 */
final class Deletions
{
    /** @var array<string, array{index: string, rule: (Closure(Model): ?string)|null, delete: (Closure(Model, User): void)|null, noRestore: ?string}> */
    private array $allowed = [];

    /** @var array<string, string> */
    private array $never = [];

    /** @var array<string, list<Closure(int): ?string>> */
    private array $uses = [];

    public function __construct(private ActivityLogger $log) {}

    /**
     * @param  string  $index  where to land once the record is gone (its list)
     * @param  (Closure(Model): ?string)|null  $rule  why this one cannot go, or null when it can
     * @param  (Closure(Model, User): void)|null  $delete  the module's own delete, when it must undo something first
     * @param  string|null  $noRestore  why a deleted one cannot come back, when its delete undid something for good
     */
    public function allow(string $alias, string $index, ?Closure $rule = null, ?Closure $delete = null, ?string $noRestore = null): void
    {
        $this->allowed[$alias] = ['index' => $index, 'rule' => $rule, 'delete' => $delete, 'noRestore' => $noRestore];
    }

    /** @return list<string> the types whose deleted records are listed for restoring */
    public function deletable(): array
    {
        return array_keys($this->allowed);
    }

    /** Why deleted records of this type cannot be restored, or null when they can. */
    public function restoreBlocker(string $alias): ?string
    {
        return isset($this->allowed[$alias]) ? $this->allowed[$alias]['noRestore'] : 'This kind of record cannot be restored.';
    }

    /** Brings an archived record back into the lists and returns where it is listed. */
    public function restore(string $alias, Model $record, User $user): string
    {
        $reason = $this->restoreBlocker($alias);
        if ($reason !== null) {
            throw new PostingException($reason);
        }
        DB::transaction(function () use ($record, $user, $alias) {
            $record->forceFill(['deleted_at' => null])->save();
            $this->log->log("{$alias}.restored", "Restored {$this->name($record)}", $record, userId: $user->id);
        });

        return $this->allowed[$alias]['index'];
    }

    public function never(string $alias, string $reason): void
    {
        $this->never[$alias] = $reason;
    }

    /** @param  Closure(int): ?string  $check  why the record with this id is still needed here, or null */
    public function usedBy(string $alias, Closure $check): void
    {
        $this->uses[$alias][] = $check;
    }

    /** Why the record cannot be deleted, or null when it can. */
    public function blocker(string $alias, Model $record): ?string
    {
        if (isset($this->never[$alias])) {
            return $this->never[$alias];
        }
        $type = $this->allowed[$alias] ?? null;
        if ($type === null) {
            return 'This kind of record cannot be deleted.';
        }
        $reason = $type['rule'] ? ($type['rule'])($record) : null;
        $id = $record->getKey();
        foreach ($this->uses[$alias] ?? [] as $check) {
            $reason ??= is_int($id) ? $check($id) : null;
        }

        return $reason ?? $this->trial($record);
    }

    /** Archives the record (the module's own way when it has one) and returns where to go next. */
    public function delete(string $alias, Model $record, User $user): string
    {
        $reason = $this->blocker($alias, $record);
        if ($reason !== null) {
            throw new PostingException($reason);
        }
        $type = $this->allowed[$alias];

        DB::transaction(function () use ($type, $record, $user, $alias) {
            $type['delete'] ? ($type['delete'])($record, $user) : $record->delete();
            $this->log->log("{$alias}.deleted", "Deleted {$this->name($record)}", $record, userId: $user->id);
        });

        return $type['index'];
    }

    /**
     * Tries a real delete and rolls it back: a foreign key that still points here makes it fail. An archived record
     * must not be one an open document still needs, so this check holds even though the delete only archives.
     */
    private function trial(Model $record): ?string
    {
        try {
            DB::transaction(function () use ($record) {
                $record->newQueryWithoutScopes()->whereKey($record->getKey())->toBase()->delete();
                throw new TrialDelete;
            });
        } catch (TrialDelete) {
            return null;
        } catch (QueryException $e) {
            if (in_array($e->errorInfo[0] ?? null, ['23000', '23503'], true)) {
                return "{$this->name($record)} is used on other records, so it stays. Mark it inactive instead.";
            }
            throw $e;
        }
    }

    public function name(Model $record): string
    {
        $name = $record->getAttribute('name') ?? $record->getAttribute('number') ?? $record->getAttribute('code');

        return is_scalar($name) ? (string) $name : 'This record';
    }
}
