<?php

namespace App\Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\Role;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Services\CurrentCompany;
use App\Modules\Foundation\Services\PermissionChecker;
use App\Modules\Foundation\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Users of the current company. Accounts are deactivated, never deleted, so history stays attributable. */
class UserController extends Controller
{
    public function __construct(private CurrentCompany $current, private ActivityLogger $log, private PermissionChecker $permissions) {}

    public function index(): Response
    {
        $company = $this->company();
        $users = $company->users()->with(['roles' => fn ($q) => $q->where('roles.company_id', $company->id)])->orderBy('name')->get();

        return Inertia::render('foundation/Users', [
            'users' => $users->map(fn (User $u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'is_active' => $u->is_active,
                'two_factor' => $u->two_factor_confirmed_at !== null,
                'role_ids' => $u->roles->pluck('id')->values(), 'roles' => $u->roles->pluck('name')->values(),
            ])->values(),
            'roles' => $company->roles()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->company();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'password' => ['required', Password::default()],
            'is_active' => ['boolean'],
            'role_ids' => ['array'],
            'role_ids.*' => [Rule::exists('roles', 'id')->where('company_id', $company->id)],
        ]);

        $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'is_active' => $data['is_active'] ?? true]);
        $user->forceFill(['email_verified_at' => now()])->save();
        $company->users()->attach($user->id);
        $user->roles()->sync($data['role_ids'] ?? []);
        $this->log->log('user.created', "Created user {$user->email}", $user);

        Toast::success('User created.');

        return back();
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $company = $this->company();
        abort_unless($company->users()->whereKey($user->id)->exists(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user)],
            'password' => ['nullable', Password::default()],
            'is_active' => ['boolean'],
            'role_ids' => ['array'],
            'role_ids.*' => [Rule::exists('roles', 'id')->where('company_id', $company->id)],
        ]);
        $active = (bool) ($data['is_active'] ?? true);

        if ($user->is($request->user()) && ! $active) {
            throw ValidationException::withMessages(['is_active' => 'You cannot deactivate your own account.']);
        }
        $this->guardLastAdmin($user, $data['role_ids'] ?? [], $active, $company->id);

        $user->fill(['name' => $data['name'], 'email' => $data['email'], 'is_active' => $active]);
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->save();

        // Only roles of THIS company are replaced; roles in other companies stay as they are.
        $keep = $user->roles()->where('roles.company_id', '!=', $company->id)->pluck('roles.id');
        $user->roles()->sync($keep->merge($data['role_ids'] ?? [])->all());
        $this->permissions->flush();
        $this->log->log('user.updated', "Updated user {$user->email}", $user, ['roles' => $data['role_ids'] ?? [], 'active' => $active]);

        Toast::success('User saved.');

        return back();
    }

    /** A company must keep at least one active user who holds a "*" role. */
    /** @param  array<int, int|string>  $newRoleIds */
    private function guardLastAdmin(User $user, array $newRoleIds, bool $active, int $companyId): void
    {
        $adminIds = Role::where('company_id', $companyId)->get()->filter(fn (Role $r) => in_array('*', $r->permissions, true))->pluck('id');
        if ($active && $adminIds->intersect($newRoleIds)->isNotEmpty()) {
            return;
        }
        $wasAdmin = $user->roles()->whereIn('roles.id', $adminIds)->exists();
        $otherAdmin = User::where('is_active', true)->whereKeyNot($user->id)->whereHas('roles', fn ($q) => $q->whereIn('roles.id', $adminIds))->exists();
        if ($wasAdmin && ! $otherAdmin) {
            throw ValidationException::withMessages(['role_ids' => 'The company needs at least one active administrator.']);
        }
    }

    private function company(): Company
    {
        return $this->current->get() ?? abort(409, 'Create or select a company first.');
    }
}
