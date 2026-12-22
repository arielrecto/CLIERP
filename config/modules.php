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
        ['key' => 'sales', 'name' => 'Sales', 'group' => 'Operations', 'requires' => ['contacts', 'products']],
        ['key' => 'inventory', 'name' => 'Inventory', 'group' => 'Operations', 'requires' => ['products']],
        ['key' => 'logistics', 'name' => 'Logistics', 'group' => 'Operations', 'requires' => ['products', 'inventory']],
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
        'CV' => 'Payment voucher', 'JV' => 'Journal voucher', 'FA' => 'Fixed asset',
    ],

    'default_roles' => [
        'Admin' => ['*'],
        'Accountant' => ['foundation.periods.view', 'foundation.numbering.view', 'foundation.activity.view', 'foundation.payments.view', 'accounting.*', 'tax.*', 'contacts.*', 'inventory.stock.view', 'inventory.movements.view', 'inventory.counts.view', 'inventory.counts.post', 'inventory.losses.view', 'inventory.valuation.view', 'inventory.levels.view', 'sales.customers.view', 'sales.orders.view', 'sales.pricing.view', 'sales.invoices.*', 'sales.credit_notes.*', 'sales.receipts.*', 'sales.salespeople.view', 'sales.commissions.view', 'sales.commissions.pay', 'purchasing.invoices.*', 'purchasing.payments.*', 'purchasing.orders.view', 'purchasing.receipts.view', 'purchasing.vendors.view', 'purchasing.performance.view', 'purchasing.returns.*'],
        'Purchasing' => ['foundation.payments.view', 'contacts.*', 'products.*', 'purchasing.requisitions.*', 'purchasing.orders.*', 'purchasing.receipts.*', 'purchasing.invoices.view', 'purchasing.invoices.create', 'purchasing.approvals.view', 'purchasing.vendors.view', 'purchasing.agreements.*', 'purchasing.rfqs.*', 'purchasing.performance.view', 'purchasing.returns.view', 'purchasing.returns.create', 'purchasing.approve.department', 'purchasing.approve.manager'],
        'Warehouse' => ['products.products.view', 'products.units.view', 'inventory.*', 'purchasing.orders.view', 'purchasing.receipts.*', 'purchasing.returns.view', 'purchasing.returns.create', 'logistics.deliveries.view', 'logistics.deliveries.create', 'logistics.deliveries.dispatch', 'logistics.vehicles.view', 'logistics.schedule.view', 'sales.orders.view'],
        'Dispatcher' => ['products.products.view', 'inventory.stock.view', 'inventory.warehouses.view', 'sales.orders.view', 'logistics.*'],
        'Sales' => ['foundation.payments.view', 'contacts.*', 'products.products.view', 'inventory.stock.view', 'sales.*'],
        'HR' => ['contacts.contacts.view', 'employees.*'],
        'External auditor' => ['foundation.periods.view', 'foundation.activity.view', 'foundation.companies.view', '*.view'],
    ],
];
