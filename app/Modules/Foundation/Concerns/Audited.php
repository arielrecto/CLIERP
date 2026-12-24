<?php

namespace App\Modules\Foundation\Concerns;

use App\Modules\Foundation\Services\ActivityLogger;

/**
 * For a model whose edits belong in its change history: each save logs the fields that changed, old and new.
 * Its module must also register it with Attachables, so the record sheet can show that history.
 */
trait Audited
{
    public static function bootAudited(): void
    {
        static::updated(function (self $model) {
            app(ActivityLogger::class)->changed($model);
        });
    }
}
