<?php

/*
 * Plain-language messages for the fields whose default message would not tell the user what is allowed.
 * Everything else comes from the framework's own validation messages, which these merge over.
 */
$code = 'Use letters, numbers, dots, dashes or underscores only, with no spaces.';
$account = 'Use the 5-digit account code from the chart of accounts, e.g. 10110.';
$tin = 'Enter the TIN as 000-000-000 or 000-000-000-00000.';
$atc = 'Use a BIR ATC such as WC158 or WI010.';

return [
    'custom' => [
        'sku' => ['regex' => $code, 'unique' => 'Another product already uses this SKU.'],
        'code' => ['regex' => $code, 'unique' => 'This code is already in use.'],
        'tin' => ['regex' => $tin, 'unique' => 'Another company already uses this TIN.'],
        'atc' => ['regex' => $atc],
        'withholding_atc' => ['regex' => $atc],
        'account_code' => ['regex' => 'Use the account code from the chart of accounts (digits only).'],
        'bank_account' => ['regex' => $account],
        'account' => ['regex' => $account],
        'credit_account' => ['regex' => $account],
        'asset_account' => ['regex' => $account],
        'accumulated_account' => ['regex' => $account],
        'expense_account' => ['regex' => $account],
        'lines' => ['required' => 'Add at least one item.', 'min' => 'Add at least one item.'],
        'user_id' => ['unique' => 'This user account is already linked to another employee.'],
        'contact_id' => ['unique' => 'This contact is already linked to another employee.'],
    ],
    'attributes' => [
        'lines.*.product_id' => 'item',
        'lines.*.quantity' => 'quantity',
        'lines.*.unit_price' => 'price',
        'lines.*.tax_rate' => 'VAT rate',
    ],
];
