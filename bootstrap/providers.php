<?php

use App\Modules\Accounting\AccountingServiceProvider;
use App\Modules\Contacts\ContactsServiceProvider;
use App\Modules\Foundation\FoundationServiceProvider;
use App\Modules\Inventory\InventoryServiceProvider;
use App\Modules\Products\ProductsServiceProvider;
use App\Modules\Tax\TaxServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    FoundationServiceProvider::class,
    ContactsServiceProvider::class,
    ProductsServiceProvider::class,
    InventoryServiceProvider::class,
    AccountingServiceProvider::class,
    TaxServiceProvider::class,
];
