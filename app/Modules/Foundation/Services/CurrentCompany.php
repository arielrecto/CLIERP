<?php

namespace App\Modules\Foundation\Services;

use App\Modules\Foundation\Models\Company;

/** The company the signed-in user is working in (request scoped). */
class CurrentCompany
{
    private ?Company $company = null;

    public function set(?Company $company): void
    {
        $this->company = $company;
    }

    public function get(): ?Company
    {
        return $this->company;
    }

    public function id(): ?int
    {
        return $this->company?->id;
    }
}
