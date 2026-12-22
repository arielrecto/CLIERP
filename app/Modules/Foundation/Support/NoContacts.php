<?php

namespace App\Modules\Foundation\Support;

use App\Modules\Foundation\Contracts\ContactDirectory;
use App\Modules\Foundation\Models\Company;

/** Used when Contacts is not installed, so Employees still works alone. */
final class NoContacts implements ContactDirectory
{
    public function enabledFor(Company $company): bool
    {
        return false;
    }

    public function active(Company $company): array
    {
        return [];
    }
}
