<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Foundation\Http\Concerns\ResolvesCompany;
use App\Modules\Foundation\Services\ActivityLogger;
use App\Modules\Foundation\Support\Toast;
use App\Modules\Purchasing\Models\ApprovalRule;
use App\Modules\Purchasing\Services\ApprovalPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ApprovalRuleController extends Controller
{
    use ResolvesCompany;

    public function __construct(private ApprovalPolicy $policy, private ActivityLogger $log) {}

    public function index(): Response
    {
        return Inertia::render('purchasing/ApprovalRules', [
            'rules' => $this->policy->ladder($this->company())->map(fn (ApprovalRule $r) => ['id' => $r->id, 'label' => $r->label, 'up_to' => $r->up_to, 'permission' => $r->permission]),
        ]);
    }

    /** Limits can change; the top rung always stays unlimited, and limits must rise from rung to rung. */
    public function update(Request $request, ApprovalRule $rule): RedirectResponse
    {
        $data = $request->validate(['up_to' => ['nullable', 'numeric', 'gt:0', 'max:9999999999']]);
        $ladder = $this->policy->ladder($this->company());
        $index = $ladder->search(fn (ApprovalRule $r) => $r->id === $rule->id);
        $isTop = $index === $ladder->count() - 1;
        $limit = isset($data['up_to']) ? number_format((float) $data['up_to'], 2, '.', '') : null;

        if ($isTop) {
            $limit = null;
        } elseif ($limit === null) {
            throw ValidationException::withMessages(['up_to' => 'Only the highest rung has no limit.']);
        } else {
            $previous = $index > 0 ? $ladder[$index - 1]->up_to : null;
            $next = $ladder[$index + 1]->up_to;
            if (($previous !== null && bccomp($limit, $previous, 2) <= 0) || ($next !== null && bccomp($limit, $next, 2) >= 0)) {
                throw ValidationException::withMessages(['up_to' => 'The limit must sit between the rungs on either side.']);
            }
        }
        $rule->update(['up_to' => $limit]);
        $this->log->log('purchasing.approval_rule.updated', "Set {$rule->label} limit to ".($limit ?? 'none'), $rule);
        Toast::success('Approval limit saved.');

        return back();
    }
}
