<?php

namespace App\Modules\Sales\Http\Concerns;

use App\Modules\Foundation\Services\PeriodLockedException;
use App\Modules\Foundation\Services\PostingException;
use Closure;
use Illuminate\Validation\ValidationException;

trait ReportsSalesRuleBreaks
{
    /**
     * Runs an action and turns a broken business rule into an error under the form field.
     *
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     */
    protected function guard(Closure $action, string $field = 'document')
    {
        try {
            return $action();
        } catch (PostingException|PeriodLockedException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
