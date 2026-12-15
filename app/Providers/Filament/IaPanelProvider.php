<?php

namespace App\Providers\Filament;

use App\Filament\Ia\Pages\AreaAnnotatorPage;
use App\Filament\Ia\Pages\GeoCollectorPage;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class IaPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('ia')
            ->path('ia')
            ->login()
            ->brandName('IA & GeoCollector')
            ->colors(['primary' => Color::Violet])
            ->discoverResources(in: app_path('Filament/Ia/Resources'), for: 'App\\Filament\\Ia\\Resources')
            ->discoverPages(in: app_path('Filament/Ia/Pages'), for: 'App\\Filament\\Ia\\Pages')
            ->pages([
                GeoCollectorPage::class,
                AreaAnnotatorPage::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Ia/Widgets'), for: 'App\\Filament\\Ia\\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class]);
    }
}
