<?php

namespace App\Modules\Foundation\Contracts;

use App\Modules\Foundation\Models\Company;

/** What other modules may ask of Contacts: the people and companies in the address book. */
interface ContactDirectory
{
    public function enabledFor(Company $company): bool;

    /** @return list<array{id: int, name: string}> */
    public function active(Company $company): array;
}
