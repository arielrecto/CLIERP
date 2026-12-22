<?php

/*
| Catalogue of CLIERP modules. A module is "installed" only when its service
| provider registers a ModuleDefinition with the ModuleRegistry. Foundation never
| imports another module; it only reads this catalogue and the registry.
| `requires` lists HARD dependencies only. Leave it empty so a module can run alone.
*/
return [
    'catalogue' => [
        ['key' => 'contacts', 'name' => 'Contacts', 'group' => 'Operations', 'requires' => []],
        ['key' => 'employees', 'name' => 'Employees', 'group' => 'Operations', 'requires' => []],
        ['key' => 'products', 'name' => 'Products', 'group' => 'Operations', 'requires' => []],
        ['key' => 'purchasing', 'name' => 'Purchasing', 'group' => 'Operations', 'requires' => ['contacts', 'products']],
        ['key' => 'sales', 'name' => 'Sales', 'group' => 'Operations', 'requires' => []],
        ['key' => 'inventory', 'name' => 'Inventory', 'group' => 'Operations', 'requires' => ['products']],
        ['key' => 'logistics', 'name' => 'Logistics', 'group' => 'Operations', 'requires' => []],
        ['key' => 'accounting', 'name' => 'Accounting', 'group' => 'Finance', 'requires' => []],
        ['key' => 'tax', 'name' => 'Tax management', 'group' => 'Finance', 'requires' => ['accounting']],
        ['key' => 'reports', 'name' => 'Reports', 'group' => 'Finance', 'requires' => []],
    ],

    // Outline section 6. Format: PREFIX-YYYY-NNNN
    'document_prefixes' => [
        'PR' => 'Purchase requisition', 'RFQ' => 'Request for quotation', 'PO' => 'Purchase order',
        'GR' => 'Goods receipt', 'RTV' => 'Vendor return', 'DM' => 'Debit memo', 'AG' => 'Purchase agreement',
        'QT' => 'Sales quotation', 'SO' => 'Sales order', 'SI' => 'Sales invoice', 'CN' => 'Credit note', 'OR' => 'Official receipt',
        'TR' => 'Stock transfer', 'ADJ' => 'Stock adjustment', 'PC' => 'Physical count', 'DR' => 'Delivery receipt',
        'CV' => 'Payment voucher', 'JV' => 'Journal voucher',
    ],

    'default_roles' => [
        'Admin' => ['*'],
        'Accountant' => ['foundation.periods.view', 'foundation.numbering.view', 'foundation.activity.view', 'foundation.payments.view', 'accounting.*', 'tax.*', 'contacts.*', 'inventory.stock.view', 'inventory.movements.view', 'purchasing.invoices.*', 'purchasing.orders.view', 'purchasing.receipts.view'],
        'Purchasing' => ['foundation.payments.view', 'contacts.*', 'products.*', 'purchasing.requisitions.*', 'purchasing.orders.*', 'purchasing.receipts.*', 'purchasing.invoices.view', 'purchasing.invoices.create', 'purchasing.approvals.view', 'purchasing.approve.department', 'purchasing.approve.manager'],
        'Warehouse' => ['products.products.view', 'products.units.view', 'inventory.*', 'purchasing.orders.view', 'purchasing.receipts.*'],
        'Sales' => ['foundation.payments.view', 'contacts.*', 'products.products.view'],
        'External auditor' => ['foundation.periods.view', 'foundation.activity.view', 'foundation.companies.view', '*.view'],
    ],
];
