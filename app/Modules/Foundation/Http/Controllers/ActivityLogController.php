<?php

namespace App\Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Models\ActivityLog;
use App\Modules\Foundation\Services\CurrentCompany;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ActivityLogController extends Controller
{
    public function index(Request $request, CurrentCompany $current): Response
    {
        $q = trim((string) $request->query('q', ''));
        $logs = ActivityLog::with('user:id,name')
            ->where(fn ($w) => $w->where('company_id', $current->id())->orWhereNull('company_id'))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('description', 'like', "%{$q}%")->orWhere('event', 'like', "%{$q}%")))
            ->latest('created_at')->latest('id')->paginate(25)->withQueryString();

        return Inertia::render('foundation/Activity', [
            'q' => $q,
            'logs' => $logs->through(fn (ActivityLog $l) => [
                'id' => $l->id, 'event' => $l->event, 'description' => $l->description,
                'user' => $l->user?->name, 'ip' => $l->ip, 'at' => $l->created_at->toIso8601String(),
            ]),
        ]);
    }
}
