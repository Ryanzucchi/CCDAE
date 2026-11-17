<?php

namespace App\Providers;

use GeoVeil\Panel;
use GeoVeil\PanelProvider;

final class InternetPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->id('internet')->path('internet')->brandName('CCDAE Internet')
            ->colors(['primary' => '#0891b2', 'accent' => '#22d3ee'])
            ->discoverResources(app_path('GeoVeil/Resources'), 'App\\GeoVeil\\Resources')
            ->discoverPages(app_path('GeoVeil/Pages'), 'App\\GeoVeil\\Pages')
            ->discoverWidgets(app_path('GeoVeil/Widgets'), 'App\\GeoVeil\\Widgets');
    }
}
