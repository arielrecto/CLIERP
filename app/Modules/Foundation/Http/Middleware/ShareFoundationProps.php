<?php

namespace App\Modules\Foundation\Http\Middleware;

use App\Models\User;
use App\Modules\Foundation\Services\AttentionFeed;
use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Foundation\Services\CurrentCompany;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Services\PermissionChecker;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Gives every page the company switcher data and a sidebar built only from enabled modules. */
class ShareFoundationProps
{
    public function __construct(
        private CurrentCompany $current,
        private ModuleRegistry $registry,
        private CompanyModules $modules,
        private PermissionChecker $permissions,
        private AttentionFeed $feed,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        Inertia::share('foundation', fn () => $this->props($request));
        // The bell: the same "waiting on someone" items the Dashboard shows.
        Inertia::share('notifications', fn () => $this->notifications($request));

        return $next($request);
    }

    /** @return list<array{title: string, detail: string, status: string, href?: string}> */
    private function notifications(Request $request): array
    {
        $user = $request->user();
        $company = $this->current->get();

        return $user instanceof User && $company ? array_slice($this->feed->for($company, $user)['attention'], 0, 10) : [];
    }

    /** @return array<string, mixed>|null */
    private function props(Request $request): ?array
    {
        $user = $request->user();
        $company = $this->current->get();
        if (! $user) {
            return null;
        }

        $navigation = [];
        if ($company) {
            foreach ($this->modules->enabled($company) as $key) {
                $def = $this->registry->find($key);
                $items = collect($def ? $def->navigation : [])
                    ->filter(fn ($i) => ! isset($i['permission']) || $this->permissions->allows($user, $i['permission'], $company))
                    ->values()->all();
                if ($def && $items) {
                    $navigation[] = ['key' => $def->key, 'name' => $def->name, 'group' => $def->group, 'icon' => $def->icon, 'items' => $items];
                }
            }
        }

        return [
            'company' => $company?->only(['id', 'name', 'currency', 'timezone']),
            'companies' => $user->accessibleCompanies()->map->only(['id', 'name'])->values(),
            'navigation' => $navigation,
            'isAdmin' => $company ? $this->permissions->hasAll($user, $company) : (bool) $user->is_super_admin,
            'permissions' => $user->is_super_admin ? ['*'] : ($company ? $this->permissions->granted($user, $company) : []),
        ];
    }
}
