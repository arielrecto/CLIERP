<?php

namespace App\Modules\Purchasing\Services;

use App\Models\User;
use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Services\PermissionChecker;
use App\Modules\Purchasing\Models\ApprovalRule;
use Illuminate\Support\Collection;

/**
 * The approval ladder: the smallest rung whose limit covers the amount says who must approve.
 * Anyone on a higher rung may approve it too.
 */
class ApprovalPolicy
{
    public const TIERS = [
        'purchasing.approve.department' => 'Department head',
        'purchasing.approve.manager' => 'Purchasing manager',
        'purchasing.approve.general' => 'General manager',
        'purchasing.approve.board' => 'Board of directors',
    ];

    public function __construct(private PermissionChecker $permissions) {}

    /** @return Collection<int, ApprovalRule> */
    public function ladder(Company $company): Collection
    {
        return ApprovalRule::withoutGlobalScopes()->where('company_id', $company->id)->get()
            ->sortBy(fn (ApprovalRule $r) => $r->up_to === null ? PHP_INT_MAX : (float) $r->up_to)->values();
    }

    /** @param  numeric-string  $amount */
    public function requiredRule(Company $company, string $amount): ?ApprovalRule
    {
        return $this->ladder($company)->first(fn (ApprovalRule $r) => $r->up_to === null || bccomp($amount, (string) $r->up_to, 2) <= 0);
    }

    /** @param  numeric-string  $amount */
    public function canApprove(User $user, Company $company, string $amount): bool
    {
        $ladder = $this->ladder($company);
        $required = $this->requiredRule($company, $amount);
        if (! $required) {
            return false;
        }
        $from = $ladder->search(fn (ApprovalRule $r) => $r->id === $required->id);

        return $ladder->slice((int) $from)->contains(fn (ApprovalRule $r) => $this->permissions->allows($user, $r->permission, $company));
    }
}
