<?php

namespace Tests\Feature\Foundation;

use App\Models\User;
use App\Modules\Foundation\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithFoundation;
use Tests\TestCase;

class UserAndRoleTest extends TestCase
{
    use InteractsWithFoundation, RefreshDatabase;

    public function test_admin_creates_a_user_with_roles_in_the_current_company(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);
        $role = $company->roles()->where('name', 'Accountant')->first();

        $this->actingAs($admin)->post(route('foundation.users.store'), [
            'name' => 'Ana Reyes', 'email' => 'ana@example.com', 'password' => 'password', 'is_active' => true, 'role_ids' => [$role->id],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $ana = User::where('email', 'ana@example.com')->firstOrFail();
        $this->assertTrue($company->users()->whereKey($ana->id)->exists());
        $this->assertTrue($ana->roles->contains($role));
        $this->assertNotNull($ana->email_verified_at);
        $this->assertDatabaseHas('activity_logs', ['event' => 'user.created']);
    }

    public function test_roles_from_another_company_are_rejected(): void
    {
        $a = $this->makeCompany('A');
        $b = $this->makeCompany('B');
        $foreign = $b->roles()->where('name', 'Admin')->first();

        $this->actingAs($this->userWithRole($a))->post(route('foundation.users.store'), [
            'name' => 'X', 'email' => 'x@example.com', 'password' => 'password', 'role_ids' => [$foreign->id],
        ])->assertSessionHasErrors('role_ids.0');
    }

    public function test_changing_roles_takes_effect_immediately(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);
        $clerk = $this->userWithRole($company, 'Warehouse');
        $this->actingAs($clerk)->get(route('foundation.users.index'))->assertForbidden();

        $this->actingAs($admin)->put(route('foundation.users.update', $clerk), [
            'name' => $clerk->name, 'email' => $clerk->email, 'is_active' => true,
            'role_ids' => [$company->roles()->where('name', 'Admin')->value('id')],
        ])->assertSessionHasNoErrors();

        $this->actingAs($clerk->fresh())->get(route('foundation.users.index'))->assertOk();
    }

    public function test_cannot_deactivate_yourself_or_remove_the_last_administrator(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);

        $this->actingAs($admin)->put(route('foundation.users.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'is_active' => false, 'role_ids' => [],
        ])->assertSessionHasErrors('is_active');

        $this->actingAs($admin)->put(route('foundation.users.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'is_active' => true, 'role_ids' => [],
        ])->assertSessionHasErrors('role_ids');
        $this->assertTrue($admin->roles()->where('name', 'Admin')->exists());
    }

    public function test_deactivated_users_are_signed_out_and_cannot_continue(): void
    {
        $company = $this->makeCompany();
        $user = $this->userWithRole($company, 'Admin', ['is_active' => false]);

        $this->actingAs($user)->get(route('foundation.users.index'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_only_users_of_the_current_company_can_be_edited(): void
    {
        $a = $this->makeCompany('A');
        $b = $this->makeCompany('B');
        $outsider = $this->userWithRole($b);

        $this->actingAs($this->userWithRole($a))->put(route('foundation.users.update', $outsider), [
            'name' => 'Hacked', 'email' => $outsider->email, 'is_active' => true,
        ])->assertNotFound();
    }

    public function test_role_crud_wildcards_and_unknown_permissions(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);

        $this->actingAs($admin)->post(route('foundation.roles.store'), ['name' => 'Viewer', 'permissions' => ['foundation.users.view']])->assertSessionHasNoErrors();
        $viewer = Role::where('name', 'Viewer')->firstOrFail();
        $this->assertTrue($viewer->grants('foundation.users.view'));
        $this->assertFalse($viewer->grants('foundation.users.create'));

        $this->actingAs($admin)->put(route('foundation.roles.update', $viewer), ['name' => 'Viewer', 'permissions' => ['bogus.perm']])->assertSessionHasErrors('permissions');
        $this->actingAs($admin)->post(route('foundation.roles.store'), ['name' => 'Viewer', 'permissions' => []])->assertSessionHasErrors('name');

        $wild = new Role(['permissions' => ['foundation.*']]);
        $this->assertTrue($wild->grants('foundation.users.view'));
        $this->assertFalse($wild->grants('inventory.stock.view'));
        $this->assertTrue((new Role(['permissions' => ['*']]))->grants('anything.at.all'));

        $this->actingAs($admin)->delete(route('foundation.roles.destroy', $viewer))->assertSessionHasNoErrors();
        $this->assertModelMissing($viewer);
    }

    public function test_role_with_users_cannot_be_deleted(): void
    {
        $company = $this->makeCompany();
        $admin = $this->userWithRole($company);
        $role = $company->roles()->where('name', 'Admin')->first();

        $this->actingAs($admin)->delete(route('foundation.roles.destroy', $role))->assertSessionHasErrors('role');
        $this->assertModelExists($role);
    }

    public function test_external_auditor_is_read_only(): void
    {
        $company = $this->makeCompany();
        $auditor = $this->userWithRole($company, 'External auditor');

        $this->actingAs($auditor)->get(route('foundation.activity.index'))->assertOk();
        $this->actingAs($auditor)->get(route('foundation.periods.index'))->assertOk();
        $this->actingAs($auditor)->post(route('foundation.periods.store'), ['year' => 2031])->assertForbidden();
        $this->actingAs($auditor)->get(route('foundation.users.index'))->assertOk();
        $this->actingAs($auditor)->post(route('foundation.users.store'), ['name' => 'X', 'email' => 'x@example.com', 'password' => 'password'])->assertForbidden();
    }
}
