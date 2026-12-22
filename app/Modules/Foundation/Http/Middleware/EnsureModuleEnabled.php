<?php

namespace App\Modules\Foundation\Http\Middleware;

use App\Modules\Foundation\Services\CompanyModules;
use App\Modules\Foundation\Services\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Route middleware `module:inventory`: 404 unless the company switched the module on. */
class EnsureModuleEnabled
{
    public function __construct(private CurrentCompany $current, private CompanyModules $modules) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        $company = $this->current->get();
        abort_unless($company && $this->modules->isEnabled($company, $module), 404);

        return $next($request);
    }
}
