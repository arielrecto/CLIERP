<?php

namespace App\Modules\Foundation\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\CompanyModule;
use Illuminate\Validation\ValidationException;

/** Per-company switches that let a client run only the modules it needs. */
class CompanyModules
{
    public function __construct(private ModuleRegistry $registry, private ActivityLogger $log) {}

    /** @return list<string> keys enabled for the company; core modules are always on. */
    public function enabled(Company $company): array
    {
        $core = collect($this->registry->installed())->filter->core->keys();

        $keys = $core->merge(CompanyModule::where('company_id', $company->id)->pluck('module'))
            ->map(fn ($key) => (string) $key)->unique()->all();

        return array_values($keys);
    }

    public function isEnabled(Company $company, string $key): bool
    {
        return in_array($key, $this->enabled($company), true);
    }

    public function enable(Company $company, string $key): void
    {
        $entry = $this->registry->catalogue()[$key] ?? null;
        if (! $entry || ! $entry['installed']) {
            throw ValidationException::withMessages(['module' => 'This module is not installed.']);
        }
        $missing = array_diff($entry['requires'] ?? [], $this->enabled($company));
        if ($missing) {
            throw ValidationException::withMessages(['module' => 'Enable first: '.implode(', ', $missing).'.']);
        }

        CompanyModule::firstOrCreate(['company_id' => $company->id, 'module' => $key]);
        $this->registry->find($key)?->onEnable?->__invoke($company);
        $this->log->log('module.enabled', "Enabled module {$entry['name']}", $company, company: $company);
    }

    public function disable(Company $company, string $key): void
    {
        $entry = $this->registry->catalogue()[$key] ?? null;
        if (! $entry || ($entry['core'] ?? false)) {
            throw ValidationException::withMessages(['module' => 'This module cannot be turned off.']);
        }
        $dependants = collect($this->registry->catalogue())
            ->filter(fn ($m) => in_array($key, $m['requires'] ?? [], true) && $this->isEnabled($company, $m['key']))
            ->pluck('name');
        if ($dependants->isNotEmpty()) {
            throw ValidationException::withMessages(['module' => 'Still needed by: '.$dependants->implode(', ').'.']);
        }

        CompanyModule::where(['company_id' => $company->id, 'module' => $key])->delete();
        $this->log->log('module.disabled', "Disabled module {$entry['name']}", $company, company: $company);
    }
}
