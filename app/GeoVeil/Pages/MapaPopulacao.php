<?php

namespace App\GeoVeil\Pages;

use GeoVeil\Filters\SelectFilter;
use GeoVeil\Layers\PolygonLayer;
use GeoVeil\Map;
use GeoVeil\Navigation\NavGroup;
use GeoVeil\Navigation\Navigation;
use GeoVeil\Navigation\NavItem;
use GeoVeil\Page;
use GeoVeil\Widgets\BarChart;
use GeoVeil\Widgets\Stat;
use Illuminate\Database\Eloquent\Builder;

final class MapaPopulacao extends Page
{
    protected static ?string $navigationLabel = 'Mapa populacional';

    protected static ?string $slug = 'mapa-populacao';

    public function map(): ?Map
    {
        $districts = PolygonLayer::make('distritos')->source($this->query('App\\Models\\Distrito')->whereNotNull('geojson')->limit(8000))
            ->geometry('geojson')->properties(['nome', 'cidade', 'populacao', 'populacao_fonte', 'populacao_atualizada_em'])
            ->colorBy('populacao', [10000, 20000, 30000], ['#ccfbf1', '#5eead4', '#14b8a6', '#0f766e'])
            ->popup(['nome' => 'Distrito', 'cidade' => 'Cidade', 'populacao' => 'População', 'populacao_fonte' => 'Fonte'])
            ->label('População por distrito');

        return Map::make('mapa_populacao')->title(self::label())->center(-57.6875, -16.07083)->zoom(10)->layout('map')->theme('dark')
            ->brand('CCDAE', '/images/ccdae-mark.svg', '/images/ccdae-mark-dark.svg')->tokens($this->tokens())->navigation($this->navigation())
            ->fitOnLoad()->selectable()->layers([$districts])->filters([SelectFilter::make('distrito_id')->label('Distrito')])
            ->widgets([
                Stat::make('População')->sum('distritos', 'populacao'),
                Stat::make('Distritos')->count('distritos'),
                BarChart::make('População por distrito')->source('distritos', 'nome', 'populacao'),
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
        return Navigation::make([NavGroup::make('Território', 'territory')->icon('map')->pinned()->items([NavItem::make('Distritos', '/admin/pages/mapa-populacao')->icon('map'), NavItem::make('Clima', '/admin/pages/mapa-clima')->icon('globe')]), NavGroup::make('Infraestrutura', 'infrastructure')->icon('building')->items([NavItem::make('Visão geral', '/admin/pages/mapa-infraestrutura')->icon('building'), NavItem::make('Energia', '/admin/pages/mapa-energia')->icon('flash'), NavItem::make('Internet', '/admin/pages/mapa-rede')->icon('globe')]), NavGroup::make('Mobilidade', 'mobility')->icon('route')->items([NavItem::make('Trânsito', '/admin/pages/mapa-transito')->icon('route'), NavItem::make('Volume de veículos', '/admin/pages/mapa-volume-veiculos')->icon('chart')])])->mode('sidebar');
    }
}
