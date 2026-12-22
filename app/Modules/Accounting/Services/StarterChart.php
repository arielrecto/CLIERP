<?php

namespace App\Modules\Accounting\Services;

use App\Modules\Accounting\Models\Account;
use App\Modules\Foundation\Models\Company;

/**
 * A curated subset of the CDA standard chart (MC 2016-06): the accounts the posting examples and statutory
 * funds need, with their official codes. The CDA site marks MC 2016-06 as repealed (replaced by MC 2022-24),
 * so the full chart must be confirmed with a CPA before go-live. The version flag stays "unconfirmed" until then.
 */
class StarterChart
{
    public const VERSION = 'starter-unconfirmed';

    /** code => [name, normal balance] */
    public const ACCOUNTS = [
        '11110' => ['Cash on Hand', 'debit'],
        '11120' => ['Checks & Other Cash Items', 'debit'],
        '11130' => ['Cash in Bank', 'debit'],
        '11150' => ['Petty Cash Fund', 'debit'],
        '11250' => ['Accounts Receivables Trade – Current', 'debit'],
        '11510' => ['Merchandise Inventory', 'debit'],
        '12110' => ['Input Tax', 'debit'],
        '12120' => ['Creditable VAT', 'debit'],
        '14110' => ['Land', 'debit'],
        '14130' => ['Building and Improvements', 'debit'],
        '14131' => ['Accumulated Depreciation – Building and Improvements', 'credit'],
        '14180' => ['Furniture, Fixtures & Equipment (FFE)', 'debit'],
        '14181' => ['Accumulated Depreciation – FFE', 'credit'],
        '14190' => ['Machineries, Tools and Equipment', 'debit'],
        '14191' => ['Accumulated Depreciation – Machineries, Tools and Equipment', 'credit'],
        '14210' => ['Transportation Equipment', 'debit'],
        '14211' => ['Accumulated Depreciation – Transportation Equipment', 'credit'],
        '14290' => ['Other Property, Plant and Equipment', 'debit'],
        '21210' => ['Accounts Payable – Trade', 'credit'],
        '21290' => ['Other Payables', 'credit'],
        '21340' => ['Withholding Tax Payable', 'credit'],
        '21350' => ['Output Tax', 'credit'],
        '21360' => ['VAT Payable', 'credit'],
        '30130' => ['Paid-up Share Capital – Common', 'credit'],
        '30400' => ['Undivided Net Surplus', 'credit'],
        '30710' => ['Reserve Fund', 'credit'],
        '30720' => ['Cooperative Education & Training Fund', 'credit'],
        '30730' => ['Community Development Fund', 'credit'],
        '30740' => ['Optional Fund', 'credit'],
        '40310' => ['Sales', 'credit'],
        '40330' => ['Sales Returns & Allowances', 'debit'],
        '40340' => ['Sales Discounts', 'debit'],
        '51000' => ['Cost of Goods Sold', 'debit'],
        '51110' => ['Purchases', 'debit'],
        '51200' => ['Inventory Loss', 'debit'],
        '72210' => ['Salaries & Wages', 'debit'],
        '72260' => ['Commission Expenses', 'debit'],
        '72530' => ['Depreciation', 'debit'],
        '73370' => ['Office Supplies', 'debit'],
        '73520' => ['Miscellaneous Expense', 'debit'],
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
