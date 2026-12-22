<?php

namespace App\Modules\Purchasing\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Purchasing\Models\ApprovalRule;

/**
 * The prototype's Approvals page: up to ₱50,000 department head, to ₱250,000 purchasing manager,
 * to ₱1,000,000 general manager, above that the board. (The Requisitions page of the prototype says
 * ₱100,000 for the general manager; the Approvals page was followed. Limits are editable per company.)
 */
class DefaultApprovalRules
{
    public const LADDER = [
        'purchasing.approve.department' => ['Department head', '50000.00'],
        'purchasing.approve.manager' => ['Purchasing manager', '250000.00'],
        'purchasing.approve.general' => ['General manager', '1000000.00'],
        'purchasing.approve.board' => ['Board of directors', null],
    ];

    public function seed(Company $company): void
    {
        foreach (self::LADDER as $permission => [$label, $upTo]) {
            ApprovalRule::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $company->id, 'permission' => $permission],
                ['label' => $label, 'up_to' => $upTo],
            );
        }
    }
}
