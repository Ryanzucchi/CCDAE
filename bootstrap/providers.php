<?php

use App\Providers\AppServiceProvider;
use App\Providers\GeoVeilPanelProvider;
use App\Providers\TransitoPanelProvider;
use App\Providers\EnergiaPanelProvider;
use App\Providers\InternetPanelProvider;

return [
    AppServiceProvider::class,
    GeoVeilPanelProvider::class,
    TransitoPanelProvider::class,
    EnergiaPanelProvider::class,
    InternetPanelProvider::class,
];
