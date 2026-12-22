<?php

namespace App\Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Foundation\Services\CurrentCompany;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Services\PermissionChecker;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Collects what each enabled module wants to show; a module that is off, or a permission the user lacks, adds nothing. */
class DashboardController extends Controller
{
    public function __construct(private ModuleRegistry $registry, private CompanyModules $modules, private PermissionChecker $permissions, private CurrentCompany $current) {}

    public function __invoke(Request $request): Response
    {
        $company = $this->current->get();
        $user = $request->user();
        $kpis = [];
        $attention = [];
        $timezone = 'Asia/Manila';

        if ($company && $user instanceof User) {
            $timezone = $company->timezone;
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
        }

        return Inertia::render('Dashboard', [
            'kpis' => array_slice($kpis, 0, 8),
            'attention' => array_slice($attention, 0, 8),
            'today' => now($timezone)->format('l, F j, Y'),
        ]);
    }
}
