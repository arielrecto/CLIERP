<?php

namespace App\Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\Role;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\CurrentCompany;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Services\PermissionChecker;
use App\Modules\Foundation\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoleController extends Controller
{
    public function __construct(private CurrentCompany $current, private ModuleRegistry $registry, private ActivityLogger $log, private PermissionChecker $checker) {}

    public function index(): Response
    {
        $company = $this->company();

        return Inertia::render('foundation/Roles', [
            'roles' => $company->roles()->withCount('users')->orderBy('name')->get()->map(fn (Role $r) => [
                'id' => $r->id, 'name' => $r->name, 'permissions' => $r->permissions, 'users_count' => $r->users_count,
            ]),
            'permissionGroups' => collect($this->registry->permissions())->groupBy(fn ($p) => explode('.', $p)[0])->map->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->company();
        $role = $company->roles()->create($this->validated($request, $company->id));
        $this->log->log('role.created', "Created role {$role->name}", $role);

        Toast::success('Role created.');

        return back();
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $company = $this->company();
        abort_unless($role->company_id === $company->id, 404);
        $data = $this->validated($request, $company->id, $role);
        $role->update($data);
        $this->checker->flush();
        $this->log->log('role.updated', "Updated role {$role->name}", $role, ['permissions' => $data['permissions']]);

        Toast::success('Role saved.');

        return back();
    }

    public function destroy(Role $role): RedirectResponse
    {
        abort_unless($role->company_id === $this->company()->id, 404);
        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['role' => 'Remove this role from its users first.']);
        }
        $role->delete();
        $this->log->log('role.deleted', "Deleted role {$role->name}");

        Toast::success('Role deleted.');

        return back();
    }

    /** @return array{name: string, permissions: list<string>} */
    private function validated(Request $request, int $companyId, ?Role $role = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('roles', 'name')->where('company_id', $companyId)->ignore($role)],
            'permissions' => ['array'],
            'permissions.*' => ['string'],
        ]);
        $permissions = $data['permissions'] ?? [];
        if ($bad = array_filter($permissions, fn (string $p) => ! $this->registry->isKnownPermission($p))) {
            throw ValidationException::withMessages(['permissions' => 'Unknown permission: '.implode(', ', $bad)]);
        }

        return ['name' => $data['name'], 'permissions' => array_values(array_unique($permissions))];
    }

    private function company(): Company
    {
        return $this->current->get() ?? abort(409, 'Create or select a company first.');
    }
}
