<?php

namespace App\Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Models\ActivityLog;
use App\Modules\Foundation\Services\Attachables;
use App\Modules\Foundation\Services\CurrentCompany;
use App\Modules\Foundation\Services\Deletions;
use App\Modules\Foundation\Services\PostingException;
use App\Modules\Foundation\Services\Reopenings;
use App\Modules\Foundation\Support\Toast;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What every record's ⋮ menu offers beyond the page's own steps: Delete (archive), Reset to draft / Reopen,
 * and, on the Deleted records page, Restore. Each type's rules come from the module that owns it.
 */
class RecordActionsController extends Controller
{
    public function __construct(private Attachables $types, private Deletions $deletions, private Reopenings $reopenings, private CurrentCompany $current) {}

    public function deletion(Request $request, string $type, int $id): JsonResponse
    {
        $record = $this->record($request, $type, $id);
        $reason = $this->canManage($request, $type) ? $this->deletions->blocker($type, $record) : 'You do not have permission to delete this.';

        return response()->json(['allowed' => $reason === null, 'reason' => $reason]);
    }

    public function destroy(Request $request, string $type, int $id): RedirectResponse
    {
        $record = $this->record($request, $type, $id);
        abort_unless($this->canManage($request, $type), 403);
        $index = $this->guard(fn () => $this->deletions->delete($type, $record, $this->user($request)), 'delete');
        Toast::success('Deleted. Find it under Deleted records to bring it back.');

        return redirect($index);
    }

    public function reopening(Request $request, string $type, int $id): JsonResponse
    {
        $option = $this->reopenings->option($type, $this->record($request, $type, $id));
        if ($option !== null && ! $this->canManage($request, $type)) {
            $option = [...$option, 'allowed' => false, 'reason' => 'You do not have permission to change this.'];
        }

        return response()->json(['option' => $option]);
    }

    public function reopen(Request $request, string $type, int $id): RedirectResponse
    {
        $record = $this->record($request, $type, $id);
        abort_unless($this->canManage($request, $type), 403);
        $this->guard(fn () => $this->reopenings->reopen($type, $record, $this->user($request)), 'reopen');
        Toast::success('Back to draft. Change it, then take it through its steps again.');

        return back();
    }

    /** Archived records the user may manage, newest first, to restore. */
    public function deleted(Request $request): Response
    {
        $rows = [];
        foreach ($this->deletions->deletable() as $type) {
            $model = $this->types->model($type);
            if ($model === null || ! $this->canManage($request, $type) || ! $this->archives($model)) {
                continue;
            }
            foreach ($this->trashed($model)->latest('deleted_at')->limit(100)->get() as $record) {
                $deletedAt = $record->getAttribute('deleted_at');
                $rows[] = [
                    'type' => $type, 'kind' => Str::ucfirst(str_replace('_', ' ', $type)), 'id' => $record->getKey(), 'name' => $this->deletions->name($record),
                    'deleted_at' => $deletedAt instanceof \DateTimeInterface ? $deletedAt->format(DATE_ATOM) : null, 'by' => $this->deletedBy($type, $record),
                    'restore' => $this->deletions->restoreBlocker($type),
                ];
            }
        }
        usort($rows, fn (array $a, array $b) => strcmp((string) $b['deleted_at'], (string) $a['deleted_at']));

        return Inertia::render('foundation/DeletedRecords', ['records' => $rows]);
    }

    public function restore(Request $request, string $type, int $id): RedirectResponse
    {
        abort_unless($this->types->has($type) && $this->canManage($request, $type), $this->types->has($type) ? 403 : 404);
        $model = $this->types->model($type) ?? abort(404);
        $record = $this->trashed($model)->whereKey($id)->first() ?? abort(404);
        $index = $this->guard(fn () => $this->deletions->restore($type, $record, $this->user($request)), 'restore');
        Toast::success('Restored. It is back in its list.');

        return redirect($index);
    }

    /**
     * @param  class-string<Model>  $model
     * @return Builder<Model>
     */
    private function trashed(string $model): Builder
    {
        $query = $model::query()->withoutGlobalScope(SoftDeletingScope::class);

        return $query->whereNotNull($query->qualifyColumn('deleted_at'));
    }

    /** @param  class-string<Model>  $model */
    private function archives(string $model): bool
    {
        return in_array(SoftDeletingScope::class, array_keys((new $model)->getGlobalScopes()), true);
    }

    private function deletedBy(string $type, Model $record): ?string
    {
        return ActivityLog::with('user:id,name')->where('company_id', $this->current->id())->where('event', "{$type}.deleted")
            ->whereIn('subject_type', [$type, $record::class])->where('subject_id', $record->getKey())->latest('id')->first()?->user?->name;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     */
    private function guard(Closure $action, string $field): mixed
    {
        try {
            return $action();
        } catch (PostingException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }

    private function record(Request $request, string $type, int $id): Model
    {
        abort_unless($this->types->has($type), 404);
        abort_unless($this->user($request)->can($this->types->viewPermission($type) ?? ''), 403);

        return $this->types->find($type, $id) ?? abort(404);
    }

    private function canManage(Request $request, string $type): bool
    {
        return $this->user($request)->can($this->types->managePermission($type) ?? '');
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(401);
    }
}
