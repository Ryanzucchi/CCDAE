<?php

namespace App\Providers;

use GeoVeil\Panel;
use GeoVeil\PanelProvider;

final class EnergiaPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->id('energia')->path('energia')->brandName('CCDAE Energia')
            ->colors(['primary' => '#d97706', 'accent' => '#fbbf24'])
            ->discoverResources(app_path('GeoVeil/Resources'), 'App\\GeoVeil\\Resources')
            ->discoverPages(app_path('GeoVeil/Pages'), 'App\\GeoVeil\\Pages')
            ->discoverWidgets(app_path('GeoVeil/Widgets'), 'App\\GeoVeil\\Widgets');
    }
}
