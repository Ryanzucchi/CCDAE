<?php

namespace App\Filament\Iptu\Pages;

use App\Filament\Iptu\Resources\Blocks\BlockResource;
use App\Models\Distrito;
use App\Models\Iptu\Block;
use Filament\Actions\Action;
use Filament\Pages\Page;

class MapaQuadras extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?string $navigationLabel = 'Mapa de Quadras';

    protected static ?string $title = 'Mapa de Quadras Urbanas';

    protected static ?string $slug = 'mapa-quadras';

    protected static ?int $navigationSort = 11;

    protected string $view = 'filament.iptu.pages.mapa-quadras';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('listBlocks')
                ->label('Tabela de Quadras')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->url(BlockResource::getUrl('index')),
            Action::make('digitalTwin')
                ->label('Mapa Digital Twin 3D')
                ->icon('heroicon-o-cube')
                ->color('primary')
                ->url(MapaEdificacoes::getUrl()),
        ];
    }

    public function getStatsProperty(): array
    {
        $totals = Block::query()
            ->selectRaw('COUNT(*) as total_blocks, COALESCE(SUM(buildings_count), 0) as total_buildings, COALESCE(SUM(built_area_m2), 0) as total_built_area, COALESCE(SUM(area_m2), 0) as total_area')
            ->first();

        return [
            'total_blocks' => (int) ($totals?->total_blocks ?? 0),
            'total_buildings' => (int) ($totals?->total_buildings ?? 0),
            'total_built_area' => (float) ($totals?->total_built_area ?? 0),
            'total_area' => (float) ($totals?->total_area ?? 0),
        ];
    }

    public function getDistritosProperty(): array
    {
        return Distrito::query()
            ->orderBy('nome')
            ->pluck('nome', 'id')
            ->all();
    }

    public function getDistrictCoordsProperty(): array
    {
        return Distrito::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get(['id', 'latitude', 'longitude'])
            ->mapWithKeys(fn ($d) => [$d->id => ['lng' => (float) $d->longitude, 'lat' => (float) $d->latitude]])
            ->all();
    }

    public function getMapCenterProperty(): array
    {
        return [
            'lng' => (float) config('maps.center.longitude', -57.6789),
            'lat' => (float) config('maps.center.latitude', -16.0714),
            'zoom' => 13.5,
        ];
    }
}
