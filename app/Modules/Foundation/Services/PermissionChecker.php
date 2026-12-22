<?php

namespace App\Modules\Foundation\Services;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\Role;
use Illuminate\Support\Collection;

class PermissionChecker
{
    /** @var array<string, Collection<int, Role>> */
    private array $roleCache = [];

    public function __construct(private CurrentCompany $current) {}

    public function allows(User $user, string $permission, ?Company $company = null): bool
    {
        if (! $user->is_active) {
            return false;
        }
        if ($user->is_super_admin) {
            return true;
        }

        return $this->roles($user, $company ?? $this->current->get())->contains(fn (Role $r) => $r->grants($permission));
    }

    /** True when the user holds every permission, e.g. "Admin" or a super admin. */
    public function hasAll(User $user, ?Company $company = null): bool
    {
        return $user->is_super_admin || $this->roles($user, $company ?? $this->current->get())->contains(fn (Role $r) => in_array('*', $r->permissions ?? [], true));
    }

    /** @return list<string> */
    public function granted(User $user, ?Company $company = null): array
    {
        $all = $this->roles($user, $company ?? $this->current->get())->flatMap(fn (Role $r) => $r->permissions)->unique()->all();

        return array_values($all);
    }

    public function flush(): void
    {
        $this->roleCache = [];
    }

    /** @return Collection<int, Role> */
    private function roles(User $user, ?Company $company): Collection
    {
        if (! $company) {
            return collect();
        }

        return $this->roleCache["{$user->id}:{$company->id}"] ??= $user->roles()->where('roles.company_id', $company->id)->get();
    }
}
