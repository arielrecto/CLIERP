<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Foundation\Models\Company;

/**
 * A minimal chart: only the accounts the outline's posting examples need, plus cash, bank and share capital.
 * It is NOT the official CDA chart. The outline says CDA MC 2016-06 may be repealed, so the real chart
 * must be confirmed with a CPA and loaded before go-live.
 */
class StarterChart
{
    public const VERSION = 'starter-unconfirmed';

    /** code => [name, normal balance] */
    public const ACCOUNTS = [
        '11110' => ['Cash on Hand', 'debit'],
        '11120' => ['Cash in Bank', 'debit'],
        '11250' => ['Accounts Receivable', 'debit'],
        '11510' => ['Merchandise Inventory', 'debit'],
        '12110' => ['Input Tax', 'debit'],
        '21210' => ['Accounts Payable', 'credit'],
        '21290' => ['Other Payables', 'credit'],
        '21350' => ['Output Tax', 'credit'],
        '31100' => ['Share Capital', 'credit'],
        '40310' => ['Sales', 'credit'],
        '40320' => ['Sales Returns and Allowances', 'debit'],
        '51200' => ['Inventory Loss', 'debit'],
        '72260' => ['Commission Expenses', 'debit'],
    ];

    public function seed(Company $company): void
    {
        foreach (self::ACCOUNTS as $code => [$name, $balance]) {
            Account::withoutGlobalScopes()->firstOrCreate(
                ['company_id' => $company->id, 'code' => (string) $code],
                ['name' => $name, 'class' => Account::classOf((string) $code), 'normal_balance' => $balance],
            );
        }
        if (! $company->setting('coa_version')) {
            $company->update(['settings' => array_merge($company->settings ?? [], ['coa_version' => self::VERSION])]);
        }
    }
}
