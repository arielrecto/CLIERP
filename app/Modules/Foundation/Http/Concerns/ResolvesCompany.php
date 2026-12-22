<?php

namespace App\Modules\Foundation\Http\Concerns;

use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CurrentCompany;

trait ResolvesCompany
{
    protected function company(): Company
    {
        return app(CurrentCompany::class)->get() ?? abort(409, 'Create or select a company first.');
    }
}
