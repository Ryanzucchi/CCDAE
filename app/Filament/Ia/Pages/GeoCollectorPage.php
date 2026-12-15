<?php

namespace App\Filament\Ia\Pages;

use Filament\Pages\Page;
use Illuminate\Support\Facades\Http;

class GeoCollectorPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?string $navigationLabel = 'GeoCollector 3D';

    protected static ?string $title = 'GeoCollector — Coleta Geoespacial Automatizada';

    protected static ?string $slug = 'geocollector';

    protected string $view = 'filament.ia.pages.geocollector';

    public function getViewData(): array
    {
        $apiBase = rtrim((string) env('GEOCOLLECTOR_API_URL', 'http://geocollector-api:8000'), '/');
        $frontendUrl = rtrim((string) env('GEOCOLLECTOR_FRONTEND_URL', 'http://localhost:5174'), '/');

        $health = ['status' => 'offline', 'services' => []];
        $collections = [];
        $routesCount = 0;

        try {
            $hResp = Http::timeout(3)->acceptJson()->get("{$apiBase}/api/v1/health");
            if ($hResp->successful()) {
                $health = $hResp->json() ?? $health;
            }

            $cResp = Http::timeout(3)->acceptJson()->get("{$apiBase}/api/v1/collections");
            if ($cResp->successful()) {
                $collections = $cResp->json('items') ?? [];
            }

            $rResp = Http::timeout(3)->acceptJson()->get("{$apiBase}/api/v1/routes");
            if ($rResp->successful()) {
                $routesCount = (int) ($rResp->json('total') ?? 0);
            }
        } catch (\Throwable) {
            // Keep page resilient if GeoCollector stack is not started yet
        }

        return [
            'apiBase' => $apiBase,
            'frontendUrl' => $frontendUrl,
            'health' => $health,
            'collections' => $collections,
            'routesCount' => $routesCount,
        ];
    }
}
