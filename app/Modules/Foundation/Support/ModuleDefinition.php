<?php

namespace App\Modules\Foundation\Support;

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
    ) {}
}
