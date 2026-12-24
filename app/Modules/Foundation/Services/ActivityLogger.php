<?php

namespace App\Modules\Foundation\Services;

use App\Modules\Foundation\Models\ActivityLog;
use App\Modules\Foundation\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use ReflectionMethod;
use ReflectionNamedType;

class ActivityLogger
{
    public const CHANGED = 'record.changed';

    /** Bookkeeping columns, and the status, whose moves are logged by the workflow that makes them. */
    private const SKIP = ['created_at', 'updated_at', 'status', 'password', 'remember_token'];

    public function __construct(private CurrentCompany $current, private Request $request) {}

    /** @param  array<string, mixed>  $properties */
    public function log(string $event, string $description, ?Model $subject = null, array $properties = [], ?Company $company = null, ?int $userId = null): ActivityLog
    {
        return ActivityLog::create([
            'company_id' => $company ? $company->id : $this->current->id(),
            'user_id' => $userId ?? $this->request->user()?->id,
            'event' => $event,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'description' => $description,
            'properties' => $properties ?: null,
            'ip' => $this->request->ip(),
        ]);
    }

    /** Log the fields an update changed, old and new, for the record's change history. */
    public function changed(Model $model): void
    {
        $changes = [];
        foreach (array_keys($model->getChanges()) as $field) {
            if (in_array($field, self::SKIP, true) || str_ends_with($field, '_at') || in_array($field, $model->getHidden(), true)) {
                continue;
            }
            $changes[] = [
                'field' => $field, 'label' => self::label($field),
                'from' => $this->display($model, $field, $model->getRawOriginal($field)),
                'to' => $this->display($model, $field, $model->getAttributes()[$field] ?? null),
            ];
        }
        $this->record($model, $changes);
    }

    /**
     * Log a document's item lines when they changed, as one before-and-after entry in its history.
     *
     * @param  list<string>  $before  one line each, as a person reads it
     * @param  list<string>  $after
     */
    public function itemsChanged(Model $model, array $before, array $after, string $label = 'items'): void
    {
        if ($before !== $after) {
            $this->record($model, [['field' => $label, 'label' => $label, 'from' => implode('; ', $before) ?: null, 'to' => implode('; ', $after) ?: null]]);
        }
    }

    /** @param  list<array{field: string, label: string, from: string|null, to: string|null}>  $changes */
    private function record(Model $model, array $changes): void
    {
        if ($changes === []) {
            return;
        }
        $companyId = $model instanceof Company ? $model->id : ($model->getAttribute('company_id') ?? $this->current->id());
        $name = $model->getAttribute('number') ?? $model->getAttribute('name') ?? $model->getAttribute('code') ?? "#{$model->getKey()}";

        ActivityLog::create([
            'company_id' => is_numeric($companyId) ? (int) $companyId : null,
            'user_id' => $this->request->user()?->id,
            'event' => self::CHANGED,
            'subject_type' => $model::class,
            'subject_id' => $model->getKey(),
            'description' => 'Changed '.implode(', ', array_column($changes, 'label')).' on '.(is_scalar($name) ? $name : ''),
            'properties' => ['changes' => $changes],
            'ip' => $this->request->ip(),
        ]);
    }

    private static function label(string $field): string
    {
        return Str::of($field)->replaceEnd('_id', '')->replace('_', ' ')->lower()->toString();
    }

    /** A stored value as a person reads it: the linked record's name for an id, plain dates and numbers. */
    private function display(Model $model, string $field, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (str_ends_with($field, '_id') && ($related = $this->related($model, $field, $value))) {
            return $related;
        }
        if ($model->hasCast($field, ['bool', 'boolean'])) {
            return $value ? 'Yes' : 'No';
        }
        $text = is_scalar($value) ? (string) $value : (string) json_encode($value);
        if (preg_match('/^\d{4}-\d{2}-\d{2} 00:00:00$/', $text)) {
            $text = substr($text, 0, 10);
        } elseif (is_numeric($text) && str_contains($text, '.')) {
            $text = rtrim(rtrim($text, '0'), '.');
        }

        return Str::limit($text, 120);
    }

    private function related(Model $model, string $field, mixed $id): ?string
    {
        $relation = Str::camel(substr($field, 0, -3));
        if (! method_exists($model, $relation)) {
            return null;
        }
        $type = (new ReflectionMethod($model, $relation))->getReturnType();
        if (! $type instanceof ReflectionNamedType || $type->getName() !== BelongsTo::class) {
            return null;
        }
        $belongsTo = $model->{$relation}();
        if (! $belongsTo instanceof BelongsTo) {
            return null;
        }
        $row = $belongsTo->getRelated()->newQueryWithoutScopes()->whereKey($id)->first();
        $name = $row?->getAttribute('name') ?? $row?->getAttribute('number') ?? $row?->getAttribute('code');

        return is_scalar($name) ? (string) $name : null;
    }
}
