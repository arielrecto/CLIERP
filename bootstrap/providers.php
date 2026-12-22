<?php

use App\Modules\Foundation\FoundationServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    FoundationServiceProvider::class,
];
