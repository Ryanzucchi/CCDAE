<?php

namespace App\GeoVeil\Pages;

use GeoVeil\Filters\SelectFilter;
use GeoVeil\Layers\PolygonLayer;
use GeoVeil\Map;
use GeoVeil\Navigation\NavGroup;
use GeoVeil\Navigation\Navigation;
use GeoVeil\Navigation\NavItem;
use GeoVeil\Page;
use GeoVeil\Sources\GeoJson;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class MapaClima extends Page
{
    protected static ?string $navigationLabel = 'Mapa climático';

    protected static ?string $slug = 'mapa-clima';

    public function map(): ?Map
    {
        $districts = $this->query('App\\Models\\Distrito')->whereNotNull('geojson')->get(['id', 'nome', 'geojson']);
        $ids = $districts->pluck('id')->all();
        $metrics = [
            'temperatura' => ['climate.temperatura_registrada', 'temperatura'],
            'sensacao_termica' => ['climate.temperatura_registrada', 'sensacao_termica'],
            'vento' => ['climate.vento_registrado', 'velocidade'],
            'chuva' => ['climate.chuva_registrada', 'precipitacao_mm'],
            'radiacao' => ['climate.radiacao_solar', 'radiacao_w_m2'],
            'uv' => ['climate.indice_uv', 'uv'],
            'particulas' => ['climate.particulas_ar', 'pm25'],
            'pressao' => ['climate.pressao_atmosferica', 'pressao_hpa'],
        ];
        $latest = [];
        foreach ($metrics as $name => [$table, $column]) {
            try {
                $query = DB::table($table)->whereIn('distrito_id', $ids);
                $latest[$name] = DB::getDriverName() === 'pgsql'
                    ? $query->selectRaw("DISTINCT ON (distrito_id) distrito_id, timestamp, {$column}")->orderBy('distrito_id')->orderByDesc('timestamp')->get()->keyBy('distrito_id')->all()
                    : $query->orderByDesc('timestamp')->get(['distrito_id', 'timestamp', $column])->groupBy('distrito_id')->map(fn ($rows) => $rows->first())->all();
            } catch (\Throwable) {
                $latest[$name] = [];
            }
        }

        $features = $districts->map(function ($district) use ($latest) {
            $properties = ['distrito_id' => $district->id, 'nome' => $district->nome];
            foreach (['temperatura', 'sensacao_termica', 'vento', 'chuva', 'radiacao', 'uv', 'particulas', 'pressao'] as $metric) {
                $row = $latest[$metric][$district->id] ?? null;
                $column = match ($metric) {
                    'temperatura', 'sensacao_termica' => $metric,
                    'vento' => 'velocidade', 'chuva' => 'precipitacao_mm', 'radiacao' => 'radiacao_w_m2',
                    'uv' => 'uv', 'particulas' => 'pm25', 'pressao' => 'pressao_hpa',
                };
                $properties[$metric] = $row?->{$column};
                if ($metric === 'temperatura') {
                    $properties['timestamp'] = $row?->timestamp;
                }
            }

            return ['type' => 'Feature', 'id' => $district->id, 'geometry' => $district->geojson, 'properties' => $properties];
        })->filter(fn ($feature) => is_array($feature['geometry']))->values()->all();
        $source = GeoJson::make(['type' => 'FeatureCollection', 'features' => $features]);
        $layer = PolygonLayer::make('clima-distritos')->source($source)
            ->colorBy('temperatura', [-5, 15, 25, 35], ['#1d4ed8', '#38bdf8', '#facc15', '#f97316', '#dc2626'])
            ->popup(['nome' => 'Distrito', 'temperatura' => 'Temperatura', 'sensacao_termica' => 'Sensação térmica', 'chuva' => 'Chuva', 'uv' => 'Índice UV', 'particulas' => 'PM2.5', 'pressao' => 'Pressão'])
            ->label('Condições climáticas');

        return Map::make('mapa_clima')->title(self::label())->center(-57.6875, -16.07083)->zoom(10)->layout('map')->theme('dark')
            ->brand('CCDAE', '/images/ccdae-mark.svg', '/images/ccdae-mark-dark.svg')->tokens($this->tokens())->navigation($this->navigation())
            ->fitOnLoad()->selectable()->layers([$layer])->filters([SelectFilter::make('distrito_id')->label('Distrito')]);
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
