<?php

namespace App\Providers;

use GeoVeil\Panel;
use GeoVeil\PanelProvider;

final class TransitoPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->id('transito')->path('transito')->brandName('CCDAE Trânsito')
            ->colors(['primary' => '#0284c7', 'accent' => '#38bdf8'])
            ->discoverResources(app_path('GeoVeil/Resources'), 'App\\GeoVeil\\Resources')
            ->discoverPages(app_path('GeoVeil/Pages'), 'App\\GeoVeil\\Pages')
            ->discoverWidgets(app_path('GeoVeil/Widgets'), 'App\\GeoVeil\\Widgets');
    }
}
