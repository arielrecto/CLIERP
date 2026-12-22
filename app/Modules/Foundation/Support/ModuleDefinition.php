<?php

namespace App\Modules\Foundation\Support;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use Closure;

/**
 * What a module tells Foundation about itself. Other modules build one of these in
 * their own service provider; Foundation never imports their classes.
 *
 * @phpstan-type NavItem array{title: string, href: string, permission?: string}
 */
final class ModuleDefinition
{
    /**
     * @param  list<array{title: string, href: string, permission?: string}>  $navigation
     * @param  list<string>  $permissions  Every permission this module can check, e.g. "inventory.stock.view".
     * @param  list<string>  $requires  Keys of modules that MUST be enabled first.
     * @param  (Closure(Company): void)|null  $onEnable  Seeds starter data; must be safe to run twice.
     * @param  (Closure(Company, User): array{kpis: list<array{label: string, value: string, note?: string, icon: string, warn?: bool}>, attention: list<array{title: string, detail: string, status: string, href?: string}>})|null  $dashboard  Figures this module adds to the Dashboard.
     * @param  string|null  $dashboardPermission  Permission a user needs to see those figures.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly string $group,
        public readonly string $icon = 'box',
        public readonly array $navigation = [],
        public readonly array $permissions = [],
        public readonly array $requires = [],
        public readonly bool $core = false,
        public readonly ?Closure $onEnable = null,
        public readonly ?Closure $dashboard = null,
        public readonly ?string $dashboardPermission = null,
    ) {}
}
