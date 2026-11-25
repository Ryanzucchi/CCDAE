<?php

namespace App\GeoVeil\Pages;

use GeoVeil\Filters\SelectFilter;
use GeoVeil\Layers\SurfaceLayer;
use GeoVeil\Map;
use GeoVeil\Navigation\NavGroup;
use GeoVeil\Navigation\Navigation;
use GeoVeil\Navigation\NavItem;
use GeoVeil\Page;
use GeoVeil\Sources\GeoJson;

final class MapaConsumo extends Page
{
    protected static ?string $navigationLabel = 'Mapa de consumo';

    protected static ?string $slug = 'mapa-consumo';

    public function map(): ?Map
    {
        $layer = SurfaceLayer::make('onda_consumo')
            ->source(GeoJson::make(['type' => 'FeatureCollection', 'features' => []]))
            ->value('value')
            ->temporal('/api/energia/analiticos', 'consumo')
            ->altitude(1750)
            ->influence(0.005)
            ->popup(['name' => 'Local', 'value' => 'Valor', 'weight' => 'Intensidade'])
            ->label('Consumo médio · superfície temporal');

        return $this->mapDefinition('mapa_consumo', $layer);
    }

    private function mapDefinition(string $id, object $layer): Map
    {
        return Map::make($id)
            ->title(self::label())->center(-57.6875, -16.07083)->zoom(10)->layout('map')
            ->theme('dark')->brand('CCDAE', '/images/ccdae-mark.svg', '/images/ccdae-mark-dark.svg')
            ->tokens($this->tokens())->navigation($this->navigation())->fitOnLoad()->selectable()
            ->layers([$layer])->filters([SelectFilter::make('distrito_id')->label('Distrito')]);
    }

    private function tokens(): array
    {
        return ['primary' => '#a855f7', 'accent' => '#c084fc', 'surface' => '#151922', 'text' => '#f1f3f8', 'muted' => '#929baa', 'border' => '#292f3b', 'font' => 'Inter, ui-sans-serif, sans-serif', 'radius' => '12px', 'density' => 'comfortable'];
    }

    private function navigation(): Navigation
    {
        return Navigation::make([
            NavGroup::make('Território', 'territory')->icon('map')->pinned()->items([NavItem::make('Distritos', '/admin/pages/mapa-populacao')->icon('map'), NavItem::make('Clima', '/admin/pages/mapa-clima')->icon('globe')]),
            NavGroup::make('Infraestrutura', 'infrastructure')->icon('building')->items([NavItem::make('Visão geral', '/admin/pages/mapa-infraestrutura')->icon('building'), NavItem::make('Energia', '/admin/pages/mapa-energia')->icon('flash'), NavItem::make('Internet', '/admin/pages/mapa-rede')->icon('globe')]),
            NavGroup::make('Mobilidade', 'mobility')->icon('route')->items([NavItem::make('Trânsito', '/admin/pages/mapa-transito')->icon('route'), NavItem::make('Volume de veículos', '/admin/pages/mapa-volume-veiculos')->icon('chart')]),
        ])->mode('sidebar');
    }
}
