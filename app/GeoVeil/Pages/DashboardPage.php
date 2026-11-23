<?php

namespace App\GeoVeil\Pages;

use GeoVeil\Page;
use GeoVeil\Panel;

abstract class DashboardPage extends Page
{
    public function render(?Panel $panel = null): mixed
    {
        $panel ??= app(Panel::class);
        $stats = collect($panel->getResources())->map(function (string $resource): ?array {
            try {
                return ['label' => $resource::label(), 'count' => $resource::model()::query()->count()];
            } catch (\Throwable) {
                return null;
            }
        })->filter()->values()->all();

        return view('geoveil::pages.dashboard', [
            'title' => static::label(),
            'stats' => $stats,
            'panel' => $panel,
        ]);
    }
}
