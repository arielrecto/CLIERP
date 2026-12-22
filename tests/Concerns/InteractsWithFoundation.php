<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\Role;
use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Foundation\Services\CompanyProvisioner;

trait InteractsWithFoundation
{
    protected function makeCompany(string $name = 'Demo Cooperative'): Company
    {
        return app(CompanyProvisioner::class)->create(['name' => $name, 'tax_class' => 'vat', 'currency' => 'PHP', 'timezone' => 'Asia/Manila', 'status' => 'active']);
    }

    /** A user who belongs to the company and holds the named role. */
    protected function userWithRole(Company $company, string $role = 'Admin', array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $company->users()->attach($user->id);
        $user->roles()->attach(Role::where(['company_id' => $company->id, 'name' => $role])->firstOrFail()->id);

        return $user;
    }

    protected function userWithPermissions(Company $company, array $permissions): User
    {
        $role = Role::create(['company_id' => $company->id, 'name' => 'Custom '.uniqid(), 'permissions' => $permissions]);
        $user = User::factory()->create();
        $company->users()->attach($user->id);
        $user->roles()->attach($role->id);

        return $user;
    }

    /** Switch modules on for a company, in dependency order. */
    protected function enableModules(Company $company, string ...$keys): void
    {
        foreach ($keys as $key) {
            app(CompanyModules::class)->enable($company, $key);
        }
    }
}
