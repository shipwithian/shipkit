<?php

use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\PassportServiceProvider;
use App\Providers\ShipKitServiceProvider;
use App\Providers\TypeScriptTransformerServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    PassportServiceProvider::class,
    ShipKitServiceProvider::class,
    TypeScriptTransformerServiceProvider::class,
];
