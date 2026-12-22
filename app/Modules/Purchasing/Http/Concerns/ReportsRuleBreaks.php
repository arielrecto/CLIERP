<?php

namespace App\Modules\Purchasing\Http\Concerns;

use App\Modules\Foundation\Services\PeriodLockedException;
use App\Modules\Foundation\Services\PostingException;
use Closure;
use Illuminate\Validation\ValidationException;

trait ReportsRuleBreaks
{
    /**
     * Runs an action and turns a broken business rule into an error under the form field.
     *
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     */
    protected function guard(Closure $action, string $field = 'lines')
    {
        try {
            return $action();
        } catch (PostingException|PeriodLockedException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
