<?php

namespace App\Modules\Foundation\Services;

use App\Modules\Foundation\Models\ActivityLog;
use App\Modules\Foundation\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class ActivityLogger
{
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
}
