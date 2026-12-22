<?php

namespace App\Modules\Contacts\Services;

use App\Modules\Contacts\Models\Contact;
use App\Modules\Foundation\Contracts\ContactDirectory;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;

/** The answer Contacts gives to other modules through the Foundation contract. */
class ContactBook implements ContactDirectory
{
    public function __construct(private CompanyModules $modules) {}

    public function enabledFor(Company $company): bool
    {
        return $this->modules->isEnabled($company, 'contacts');
    }

    public function active(Company $company): array
    {
        if (! $this->enabledFor($company)) {
            return [];
        }

        return array_values(Contact::withoutGlobalScopes()->where('company_id', $company->id)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ->map(fn (Contact $c) => ['id' => $c->id, 'name' => $c->name])->all());
    }
}
