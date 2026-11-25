<?php

namespace App\GeoVeil\Pages;

use GeoVeil\Filters\SelectFilter;
use GeoVeil\Layers\LineLayer;
use GeoVeil\Map;
use GeoVeil\Navigation\NavGroup;
use GeoVeil\Navigation\Navigation;
use GeoVeil\Navigation\NavItem;
use GeoVeil\Page;
use GeoVeil\Widgets\BarChart;
use GeoVeil\Widgets\Stat;
use Illuminate\Database\Eloquent\Builder;

final class MapaTransito extends Page
{
    protected static ?string $navigationLabel = 'Mapa de trânsito';

    protected static ?string $slug = 'mapa-transito';

    public function map(): ?Map
    {
        $layer = LineLayer::make('vias')
            ->source($this->query('App\\Models\\ViaTransito')->whereNotNull('geojson')->limit(8000))
            ->geometry('geojson')
            ->properties(['nome', 'nivel_congestionamento', 'velocidade_media', 'volume_veiculos', 'distrito_id'])
            ->popup(['nome' => 'Nome', 'nivel_congestionamento' => 'Congestionamento', 'velocidade_media' => 'Velocidade média'])
            ->label('Vias de trânsito')
            ->colorByCategory('nivel_congestionamento', ['#22c55e', '#eab308', '#f97316', '#ef4444'], ['livre', 'moderado', 'intenso', 'parado'])
            ->flowDirection('direcao_fluxo')
            ->recordAction('Editar via', '/admin/via-transitos/{id}/edit');

        return Map::make('mapa_transito')
            ->title(self::label())->center(-57.6875, -16.07083)->zoom(10)->layout('map')->theme('dark')
            ->brand('CCDAE', '/images/ccdae-mark.svg', '/images/ccdae-mark-dark.svg')->tokens($this->tokens())
            ->navigation($this->navigation())->fitOnLoad()->selectable()->layers([$layer])
            ->filters([SelectFilter::make('distrito_id')->label('Distrito')])
            ->widgets([
                Stat::make('Vias exibidas')->count('vias'),
                BarChart::make('Volume por via')->source('vias', 'nome', 'volume_veiculos'),
            ]);
    }

    private function query(string $model): Builder
    {
        abort_unless(class_exists($model), 404, 'Modelo geoespacial não disponível.');

        return $model::query();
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
