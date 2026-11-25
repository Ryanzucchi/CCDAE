<?php

namespace App\GeoVeil\Pages;

use GeoVeil\Filters\SelectFilter;
use GeoVeil\Layers\LineLayer;
use GeoVeil\Layers\PointLayer;
use GeoVeil\Map;
use GeoVeil\MapModules\Buildings3D;
use GeoVeil\Navigation\NavGroup;
use GeoVeil\Navigation\Navigation;
use GeoVeil\Navigation\NavItem;
use GeoVeil\Page;
use GeoVeil\Widgets\Stat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class MapaInfraestrutura extends Page
{
    protected static ?string $navigationLabel = 'Mapa de infraestrutura';

    protected static ?string $slug = 'mapa-infraestrutura';

    public function map(): ?Map
    {
        $roads = LineLayer::make('vias')->source($this->query('App\\Models\\ViaTransito')->whereNotNull('geojson')->limit(8000))
            ->geometry('geojson')->properties(['nome', 'nivel_congestionamento', 'velocidade_media', 'distrito_id'])
            ->popup(['nome' => 'Nome', 'nivel_congestionamento' => 'Congestionamento', 'velocidade_media' => 'Velocidade média'])->label('Vias')
            ->colorByCategory('nivel_congestionamento', ['#22c55e', '#eab308', '#f97316', '#ef4444'], ['livre', 'moderado', 'intenso', 'parado'])
            ->flowDirection('direcao_fluxo')->recordAction('Editar via', '/admin/via-transitos/{id}/edit');
        $cables = LineLayer::make('cabeamentos')->source($this->query('App\\Models\\Cabeamento')->whereNotNull('geojson')->limit(8000))
            ->geometry('geojson')->properties(['nome', 'tipo_cabo', 'distrito_id'])->popup(['nome' => 'Nome', 'tipo_cabo' => 'Tipo'])
            ->label('Cabeamentos')->recordAction('Editar cabeamento', '/admin/cabeamentos/{id}/edit');
        $poles = PointLayer::make('postes')->source($this->query('App\\Models\\Poste')->whereNotNull('longitude')->whereNotNull('latitude')->limit(8000))
            ->coordinates('longitude', 'latitude')->properties(['codigo_patrimonio', 'estado_conservacao', 'distrito_id'])
            ->popup(['codigo_patrimonio' => 'Patrimônio', 'estado_conservacao' => 'Estado'])->label('Postes')->cluster(42, 13)
            ->recordAction('Editar poste', '/admin/postes/{id}/edit');
        $antennas = PointLayer::make('antenas')->source($this->query('App\\Models\\Antena')->whereNotNull('longitude')->whereNotNull('latitude')->limit(8000))
            ->coordinates('longitude', 'latitude')->properties(['codigo_patrimonio', 'tipo_sinal', 'distrito_id'])
            ->popup(['codigo_patrimonio' => 'Patrimônio', 'tipo_sinal' => 'Sinal'])->label('Antenas')->cluster(42, 13)
            ->recordAction('Editar antena', '/admin/antenas/{id}/edit');
        $equipment = PointLayer::make('equipamentos')->source($this->query('App\\Models\\EquipamentoInfraestrutura')->whereNotNull('longitude')->whereNotNull('latitude')->limit(8000))
            ->coordinates('longitude', 'latitude')->properties(['nome', 'tipo', 'distrito_id'])->popup(['nome' => 'Nome', 'tipo' => 'Tipo'])
            ->label('Equipamentos')->cluster(42, 13)->recordAction('Editar equipamento', '/admin/equipamento-infraestruturas/{id}/edit');
        $layers = [$roads, $cables, $poles, $antennas, $equipment];
        if (class_exists('App\\Models\\OsmBuilding')) {
            try {
                if (DB::table('infrastructure.osm_buildings')->limit(1)->exists()) {
                    $layers[] = Buildings3D::layer('/api/infrastructure-map/buildings');
                }
            } catch (\Throwable) {
            }
        }

        return Map::make('mapa_infraestrutura')->title(self::label())->center(-57.6875, -16.07083)->zoom(10)->layout('map')->theme('dark')
            ->brand('CCDAE', '/images/ccdae-mark.svg', '/images/ccdae-mark-dark.svg')->tokens($this->tokens())->navigation($this->navigation())
            ->fitOnLoad()->selectable()->layers($layers)->filters([SelectFilter::make('distrito_id')->label('Distrito')])
            ->widgets([Stat::make('Vias')->count('vias'), Stat::make('Equipamentos')->count('equipamentos')]);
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
