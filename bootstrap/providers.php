<?php

use App\Modules\Accounting\AccountingServiceProvider;
use App\Modules\Contacts\ContactsServiceProvider;
use App\Modules\Employees\EmployeesServiceProvider;
use App\Modules\Foundation\FoundationServiceProvider;
use App\Modules\Inventory\InventoryServiceProvider;
use App\Modules\Logistics\LogisticsServiceProvider;
use App\Modules\Products\ProductsServiceProvider;
use App\Modules\Purchasing\PurchasingServiceProvider;
use App\Modules\Sales\SalesServiceProvider;
use App\Modules\Tax\TaxServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    FoundationServiceProvider::class,
    ContactsServiceProvider::class,
    EmployeesServiceProvider::class,
    ProductsServiceProvider::class,
    PurchasingServiceProvider::class,
    InventoryServiceProvider::class,
    LogisticsServiceProvider::class,
    SalesServiceProvider::class,
    AccountingServiceProvider::class,
    TaxServiceProvider::class,
];
