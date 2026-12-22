<?php

namespace App\Modules\Foundation\Concerns;

use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\Role;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Added to the User model: which companies a user may enter and which roles they hold. */
trait HasCompanyAccess
{
    /** @return BelongsToMany<Company, $this> */
    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class);
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class);
    }

    /** Companies the user may switch into. Super admins see all active companies. */
    /** @return Collection<int, Company> */
    public function accessibleCompanies(): Collection
    {
        $query = $this->is_super_admin ? Company::query() : $this->companies();

        return $query->where('companies.status', 'active')->orderBy('companies.name')->get();
    }
}
