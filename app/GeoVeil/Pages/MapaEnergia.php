<?php

namespace App\GeoVeil\Pages;

use GeoVeil\Filters\SelectFilter;
use GeoVeil\Layers\LineLayer;
use GeoVeil\Layers\PointLayer;
use GeoVeil\Map;
use GeoVeil\Navigation\NavGroup;
use GeoVeil\Navigation\Navigation;
use GeoVeil\Navigation\NavItem;
use GeoVeil\Page;
use Illuminate\Database\Eloquent\Builder;

final class MapaEnergia extends Page
{
    protected static ?string $navigationLabel = 'Mapa de energia';

    protected static ?string $slug = 'mapa-energia';

    public function map(): ?Map
    {
        $cables = LineLayer::make('cabeamentos')->source($this->query('App\\Models\\Cabeamento')->whereNotNull('geojson')->limit(8000))
            ->geometry('geojson')->properties(['nome', 'tipo_cabo', 'capacidade', 'distrito_id'])
            ->popup(['nome' => 'Nome', 'tipo_cabo' => 'Tipo', 'capacidade' => 'Capacidade'])->label('Rede elétrica')
            ->colorByCategory('tipo_cabo', ['#06b6d4', '#facc15', '#ef4444', '#3b82f6'], ['fibra_optica', 'fibra_backbone', 'eletrico_alta_tensao', 'outro']);
        $poles = PointLayer::make('postes')->source($this->query('App\\Models\\Poste')->whereNotNull('longitude')->whereNotNull('latitude')->limit(8000))
            ->coordinates('longitude', 'latitude')->properties(['codigo_patrimonio', 'possui_iluminacao', 'distrito_id'])
            ->popup(['codigo_patrimonio' => 'Patrimônio', 'possui_iluminacao' => 'Iluminação'])->label('Postes')->cluster();
        $equipment = PointLayer::make('equipamentos')->source($this->query('App\\Models\\EquipamentoInfraestrutura')->whereNotNull('longitude')->whereNotNull('latitude')->limit(8000))
            ->coordinates('longitude', 'latitude')->properties(['nome', 'tipo', 'distrito_id'])
            ->popup(['nome' => 'Nome', 'tipo' => 'Tipo'])->label('Equipamentos')->cluster();

        return Map::make('mapa_energia')->title(self::label())->center(-57.6875, -16.07083)->zoom(10)->layout('map')->theme('dark')
            ->brand('CCDAE', '/images/ccdae-mark.svg', '/images/ccdae-mark-dark.svg')->tokens($this->tokens())->navigation($this->navigation())
            ->fitOnLoad()->selectable()->layers([$cables, $poles, $equipment])->filters([SelectFilter::make('distrito_id')->label('Distrito')]);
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
