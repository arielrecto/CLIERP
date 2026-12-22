<?php

namespace App\Modules\Foundation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Foundation\Services\CurrentCompany;
use App\Modules\Foundation\Services\ModuleRegistry;
use App\Modules\Foundation\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ModuleController extends Controller
{
    public function __construct(private CurrentCompany $current, private ModuleRegistry $registry, private CompanyModules $modules) {}

    public function index(): Response
    {
        $enabled = $this->modules->enabled($this->company());

        return Inertia::render('foundation/Modules', [
            'modules' => collect($this->registry->catalogue())->map(fn ($m) => [
                'key' => $m['key'], 'name' => $m['name'], 'group' => $m['group'], 'requires' => $m['requires'] ?? [],
                'installed' => $m['installed'], 'core' => $m['core'] ?? false, 'enabled' => in_array($m['key'], $enabled, true),
            ])->values(),
        ]);
    }

    public function update(Request $request, string $module): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['required', 'boolean']]);
        $data['enabled'] ? $this->modules->enable($this->company(), $module) : $this->modules->disable($this->company(), $module);

        Toast::success('Modules updated.');

        return back();
    }

    private function company(): Company
    {
        return $this->current->get() ?? abort(409, 'Create or select a company first.');
    }
}
