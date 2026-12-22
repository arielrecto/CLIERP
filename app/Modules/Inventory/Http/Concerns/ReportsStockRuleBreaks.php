<?php

namespace App\Modules\Inventory\Http\Concerns;

use App\Modules\Foundation\Services\PeriodLockedException;
use App\Modules\Foundation\Services\PostingException;
use Closure;
use Illuminate\Validation\ValidationException;

trait ReportsStockRuleBreaks
{
    /**
     * Runs an action and turns a broken stock or posting rule into an error under the named field.
     *
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     */
    protected function guard(Closure $action, string $field)
    {
        try {
            return $action();
        } catch (PostingException|PeriodLockedException $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
