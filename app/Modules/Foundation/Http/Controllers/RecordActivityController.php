<?php

namespace App\Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Models\ActivityLog;
use App\Modules\Foundation\Services\Attachables;
use App\Modules\Foundation\Services\CurrentCompany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** One record's history, newest first, for the panel beside its sheet. Access follows the record's own view permission. */
class RecordActivityController extends Controller
{
    public function __invoke(Request $request, string $type, int $id, Attachables $types, CurrentCompany $current): JsonResponse
    {
        abort_unless($types->has($type), 404);
        abort_unless($request->user()?->can($types->viewPermission($type) ?? '') ?? false, 403);
        $record = $types->find($type, $id) ?? abort(404);

        $entries = ActivityLog::with('user:id,name')
            ->where('company_id', $current->id())
            ->whereIn('subject_type', [$type, $record::class])->where('subject_id', $record->getKey())
            ->latest('created_at')->latest('id')->limit(100)->get()
            ->map(fn (ActivityLog $l) => [
                'id' => $l->id, 'event' => $l->event, 'description' => $l->description, 'user' => $l->user?->name,
                'at' => $l->created_at->toIso8601String(), 'changes' => $l->changeList(),
            ]);

        return response()->json(['entries' => $entries]);
    }
}
