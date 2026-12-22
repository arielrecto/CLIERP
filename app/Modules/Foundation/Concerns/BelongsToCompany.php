<?php

namespace App\Modules\Foundation\Concerns;

use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For every table that holds one company's data. Inside a request, queries only see the
 * working company's rows and new rows get its id. Outside a request (seeders, jobs)
 * nothing is filtered, so callers there must pass company_id themselves.
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $query) {
            if ($id = app(CurrentCompany::class)->id()) {
                $query->where($query->getModel()->getTable().'.company_id', $id);
            }
        });

        static::creating(function ($model) {
            $model->company_id ??= app(CurrentCompany::class)->id();
        });
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
