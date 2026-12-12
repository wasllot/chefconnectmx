<?php

use App\Providers\AppServiceProvider;
use App\Providers\BackOfficeServiceProvider;
use App\Providers\BookingServiceProvider;
use App\Providers\CatalogIdentityServiceProvider;
use App\Providers\CmsServiceProvider;
use App\Providers\FoundationServiceProvider;
use App\Providers\PanelsServiceProvider;
use App\Providers\RiskServiceProvider;
use App\Providers\StudioServiceProvider;

return [
    AppServiceProvider::class,
    FoundationServiceProvider::class,
    BookingServiceProvider::class,
    StudioServiceProvider::class,
    BackOfficeServiceProvider::class,
    CatalogIdentityServiceProvider::class,
    CmsServiceProvider::class,
    PanelsServiceProvider::class,
    // Dinero y riesgo (F5): reclamaciones con evidencia, contracargos, antifraude de CLABE y bandeja de salida de correos.
    RiskServiceProvider::class,
];
