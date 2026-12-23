<?php

namespace App\Modules\Foundation\Services;

use App\Models\User;
use App\Modules\Foundation\Models\Company;

/** What every enabled module wants to show on the Dashboard: figures, and items waiting on someone. Also feeds the notification bell. */
class AttentionFeed
{
    public function __construct(private ModuleRegistry $registry, private CompanyModules $modules, private PermissionChecker $permissions) {}

    /**
     * @return array{kpis: list<array{label: string, value: string, note?: string, icon: string, warn?: bool}>, attention: list<array{title: string, detail: string, status: string, href?: string}>}
     */
    public function for(Company $company, User $user): array
    {
        $kpis = [];
        $attention = [];
        foreach ($this->modules->enabled($company) as $key) {
            $def = $this->registry->find($key);
            if (! $def || ! $def->dashboard) {
                continue;
            }
            if ($def->dashboardPermission && ! $this->permissions->allows($user, $def->dashboardPermission, $company)) {
                continue;
            }
            $widgets = ($def->dashboard)($company, $user);
            array_push($kpis, ...$widgets['kpis']);
            array_push($attention, ...$widgets['attention']);
        }

        return ['kpis' => $kpis, 'attention' => $attention];
    }
}
