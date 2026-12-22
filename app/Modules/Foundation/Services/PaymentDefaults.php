<?php

namespace App\Modules\Foundation\Services;

use App\Modules\Foundation\Models\Company;
use App\Modules\Foundation\Models\PaymentMethod;
use App\Modules\Foundation\Models\PaymentTerm;

/** Starter payment terms and methods from the outline. Safe to run again: existing names are left alone. */
class PaymentDefaults
{
    public const TERMS = [
        ['Immediate', 'immediate', 0, 0, 0, 0],
        ['Cash on delivery', 'cod', 0, 0, 0, 0],
        ['Net 7', 'net', 7, 0, 0, 0],
        ['Net 15', 'net', 15, 0, 0, 0],
        ['Net 30', 'net', 30, 0, 0, 0],
        ['Net 45', 'net', 45, 0, 0, 0],
        ['2/10 Net 30', 'net', 30, 2, 10, 0],
        ['50% down payment', 'down_payment', 0, 0, 0, 50],
    ];

    public const METHODS = [
        ['Cash', 'both'], ['Check', 'both'], ['InstaPay', 'both'], ['PESONet', 'both'],
        ['GCash', 'both'], ['Maya', 'both'], ['Salary deduction', 'receive'],
    ];

    public function seed(Company $company): void
    {
        foreach (self::TERMS as [$name, $type, $days, $disc, $discDays, $down]) {
            PaymentTerm::withoutGlobalScopes()->firstOrCreate(['company_id' => $company->id, 'name' => $name], [
                'type' => $type, 'days' => $days, 'discount_percent' => $disc, 'discount_days' => $discDays, 'down_payment_percent' => $down,
            ]);
        }
        foreach (self::METHODS as [$name, $direction]) {
            PaymentMethod::withoutGlobalScopes()->firstOrCreate(['company_id' => $company->id, 'name' => $name], ['direction' => $direction]);
        }
    }
}
