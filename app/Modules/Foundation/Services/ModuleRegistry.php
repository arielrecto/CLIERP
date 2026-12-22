<?php

namespace App\Modules\Foundation\Services;

use App\Modules\Foundation\Support\ModuleDefinition;

/** Knows which modules are installed in this codebase (not which a company has switched on). */
class ModuleRegistry
{
    /** @var array<string, ModuleDefinition> */
    private array $installed = [];

    public function register(ModuleDefinition $module): void
    {
        $this->installed[$module->key] = $module;
    }

    /** @return array<string, ModuleDefinition> */
    public function installed(): array
    {
        return $this->installed;
    }

    public function find(string $key): ?ModuleDefinition
    {
        return $this->installed[$key] ?? null;
    }

    /**
     * Catalogue entries (planned modules too), flagged with whether they are installed.
     *
     * @return array<string, array<string, mixed>>
     */
    public function catalogue(): array
    {
        $rows = [];
        foreach (config('modules.catalogue', []) as $entry) {
            $rows[$entry['key']] = $entry + ['installed' => isset($this->installed[$entry['key']])];
        }
        foreach ($this->installed as $m) {
            $rows[$m->key] = ['key' => $m->key, 'name' => $m->name, 'group' => $m->group, 'requires' => $m->requires, 'installed' => true, 'core' => $m->core];
        }

        return $rows;
    }

    /** @return list<string> */
    public function permissions(): array
    {
        $all = [];
        foreach ($this->installed as $module) {
            array_push($all, ...$module->permissions);
        }
        $all = array_values(array_unique($all));
        sort($all);

        return $all;
    }
}
