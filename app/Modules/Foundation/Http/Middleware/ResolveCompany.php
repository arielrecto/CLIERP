<?php

namespace App\Modules\Foundation\Http\Middleware;

use App\Modules\Foundation\Services\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Picks the working company from the session (or the first one the user can enter). */
class ResolveCompany
{
    public function __construct(private CurrentCompany $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($user = $request->user()) {
            $companies = $user->accessibleCompanies();
            $company = $companies->firstWhere('id', $request->session()->get('company_id')) ?? $companies->first();
            $request->session()->put('company_id', $company?->id);
            $this->current->set($company);
        }

        return $next($request);
    }
}
