<?php
namespace App\GeoVeil\Pages;
use GeoVeil\Map;
use GeoVeil\Page;
abstract class MapPage extends Page
{
    public function map(): ?Map
    {
        $slug = static::slug();
        if (! str_contains($slug, 'mapa')) return null;
        $layers = match ($slug) {
            'mapa-infraestrutura' => $this->infrastructureLayers(),
            'mapa-energia' => [$this->waveLayer('/api/energia/analiticos', 'densidade', 'Densidade de postes')],
            'mapa-consumo' => [$this->waveLayer('/api/energia/analiticos', 'consumo', 'Consumo médio')],
            'mapa-rede' => [$this->waveLayer('/api/internet/analiticos', 'densidade_rede', 'Densidade da rede')],
            'mapa-demanda' => [$this->waveLayer('/api/internet/analiticos', 'demanda', 'Demanda potencial')],
            'mapa-clima' => $this->climateLayers(),
            'mapa-volume-veiculos' => [$this->waveLayer('/api/transito/intensidade', 'volume', 'Volume de veículos')],
            'mapa-infracoes' => [$this->waveLayer('/api/transito/intensidade', 'infracoes', 'Infrações')],
            'mapa-acidentes' => [$this->waveLayer('/api/transito/intensidade', 'acidentes', 'Acidentes')],
            'mapa-obras' => [$this->waveLayer('/api/transito/intensidade', 'obras', 'Obras')],
            'mapa-transito', 'mapa-volume-veiculos', 'mapa-infracoes', 'mapa-acidentes', 'mapa-obras' => $this->trafficLayers(),
            default => [$this->polygonLayer('distritos', 'App\\Models\\Distrito', 'geojson', ['nome'], 'Distritos')],
        };
        $map = Map::make(str_replace('-', '_', $slug))
            ->title(static::label())
            ->center(-57.6875, -16.07083)
            ->zoom(10)
            ->layout('map')
            ->fitOnLoad()
            ->selectable()
            ->layers($layers);

        if (in_array($slug, ['mapa-infraestrutura', 'mapa-energia', 'mapa-consumo', 'mapa-rede', 'mapa-demanda', 'mapa-clima', 'mapa-transito', 'mapa-volume-veiculos', 'mapa-infracoes', 'mapa-acidentes', 'mapa-obras'], true)) {
            $map->filters([
                \GeoVeil\Filters\SelectFilter::make('distrito_id')->label('Distrito'),
            ]);
        }

        if ($slug === 'mapa-transito') {
            $map->widgets([
                \GeoVeil\Widgets\Stat::make('Vias exibidas')->count('vias'),
                \GeoVeil\Widgets\BarChart::make('Volume por via')->source('vias', 'nome', 'volume_veiculos'),
            ]);
        }

        if ($slug === 'mapa-infraestrutura') {
            $map->widgets([
                \GeoVeil\Widgets\Stat::make('Vias')->count('vias'),
                \GeoVeil\Widgets\Stat::make('Equipamentos')->count('equipamentos'),
            ]);
        }

        return $map;
    }

    protected function waveLayer(string $endpoint, string $key, string $label): object
    {
        return \GeoVeil\Layers\SurfaceLayer::make('onda_'.$key)
            ->source(\GeoVeil\Sources\GeoJson::make(['type' => 'FeatureCollection', 'features' => []]))
            ->value('value')
            ->temporal($endpoint, $key)
            ->altitude(1750)
            ->influence(0.005)
            ->popup(['name' => 'Local', 'value' => 'Valor', 'weight' => 'Intensidade'])
            ->label($label.' · superfície temporal');
    }

    /** Build the legacy district climate view from the latest readings. */
    protected function climateLayers(): array
    {
        $districts = $this->query('App\\Models\\Distrito')
            ->whereNotNull('geojson')
            ->get(['id', 'nome', 'geojson']);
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
                $query = \Illuminate\Support\Facades\DB::table($table)->whereIn('distrito_id', $ids);
                if (\Illuminate\Support\Facades\DB::getDriverName() === 'pgsql') {
                    // PostgreSQL can select one latest row per district without
                    // sorting the complete time-series table in PHP.
                    $latest[$name] = $query
                        ->selectRaw("DISTINCT ON (distrito_id) distrito_id, timestamp, {$column}")
                        ->orderBy('distrito_id')
                        ->orderByDesc('timestamp')
                        ->get()
                        ->keyBy('distrito_id')
                        ->all();
                } else {
                    $latest[$name] = $query
                        ->orderByDesc('timestamp')
                        ->get(['distrito_id', 'timestamp', $column])
                        ->groupBy('distrito_id')
                        ->map(fn ($rows) => $rows->first())
                        ->all();
                }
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
                    'vento' => 'velocidade',
                    'chuva' => 'precipitacao_mm',
                    'radiacao' => 'radiacao_w_m2',
                    'uv' => 'uv',
                    'particulas' => 'pm25',
                    'pressao' => 'pressao_hpa',
                };
                $properties[$metric] = $row?->{$column};
                if ($metric === 'temperatura') $properties['timestamp'] = $row?->timestamp;
            }

            return ['type' => 'Feature', 'id' => $district->id, 'geometry' => $district->geojson, 'properties' => $properties];
        })->filter(fn ($feature) => is_array($feature['geometry']))->values()->all();

        $source = \GeoVeil\Sources\GeoJson::make(['type' => 'FeatureCollection', 'features' => $features]);

        return [
            \GeoVeil\Layers\PolygonLayer::make('clima-distritos')
                ->source($source)
                ->colorBy('temperatura', [-5, 15, 25, 35], ['#1d4ed8', '#38bdf8', '#facc15', '#f97316', '#dc2626'])
                ->popup(['nome' => 'Distrito', 'temperatura' => 'Temperatura', 'sensacao_termica' => 'Sensação térmica', 'chuva' => 'Chuva', 'uv' => 'Índice UV', 'particulas' => 'PM2.5', 'pressao' => 'Pressão'])
                ->label('Condições climáticas'),
        ];
    }

    protected function polygonLayer(string $id, string $model, string $geometry, array $properties, string $label): object
    {
        $query = $this->query($model)->whereNotNull($geometry)->limit(8000);
        return \GeoVeil\Layers\PolygonLayer::make($id)->source($query)->geometry($geometry)->properties($properties)->popup(array_combine($properties, array_map(fn ($field) => \Illuminate\Support\Str::headline($field), $properties)))->label($label);
    }

    protected function lineLayer(string $id, string $model, string $geometry, array $properties, string $label): object
    {
        $query = $this->query($model)->whereNotNull($geometry)->limit(8000);
        return \GeoVeil\Layers\LineLayer::make($id)->source($query)->geometry($geometry)->properties(array_values(array_unique(array_merge($properties, ['distrito_id']))))->popup(array_combine($properties, array_map(fn ($field) => \Illuminate\Support\Str::headline($field), $properties)))->label($label);
    }

    protected function pointLayer(string $id, string $model, array $properties, string $label): object
    {
        $query = $this->query($model)->whereNotNull('longitude')->whereNotNull('latitude')->limit(8000);
        return \GeoVeil\Layers\PointLayer::make($id)->source($query)->coordinates('longitude', 'latitude')->properties(array_values(array_unique(array_merge($properties, ['distrito_id']))))->popup(array_combine($properties, array_map(fn ($field) => \Illuminate\Support\Str::headline($field), $properties)))->label($label);
    }

    protected function buildingLayer(): ?object
    {
        $model = 'App\\Models\\OsmBuilding';
        if (! class_exists($model)) return null;
        try {
            if (! \Illuminate\Support\Facades\DB::table('infrastructure.osm_buildings')->limit(1)->exists()) return null;
        } catch (\Throwable) {
            return null;
        }
        return \GeoVeil\MapModules\Buildings3D::layer('/api/infrastructure-map/buildings');
    }

    protected function infrastructureLayers(): array
    {
        $layers = [
            $this->lineLayer('vias', 'App\\Models\\ViaTransito', 'geojson', ['nome', 'nivel_congestionamento', 'velocidade_media'], 'Vias')
                ->colorByCategory('nivel_congestionamento', ['#22c55e', '#eab308', '#f97316', '#ef4444'], ['livre', 'moderado', 'intenso', 'parado'])
                ->flowDirection('direcao_fluxo')
                ->recordAction('Editar via', '/admin/via-transitos/{id}/edit'),
            $this->lineLayer('cabeamentos', 'App\\Models\\Cabeamento', 'geojson', ['nome', 'tipo_cabo'], 'Cabeamentos')
                ->colorByCategory('tipo_cabo', ['#06b6d4', '#facc15', '#ef4444', '#3b82f6'], ['fibra_optica', 'fibra_backbone', 'eletrico_alta_tensao', 'outro'])
                ->recordAction('Editar cabeamento', '/admin/cabeamentos/{id}/edit'),
            $this->pointLayer('postes', 'App\\Models\\Poste', ['codigo_patrimonio', 'estado_conservacao'], 'Postes')
                ->cluster(42, 13)->recordAction('Editar poste', '/admin/postes/{id}/edit'),
            $this->pointLayer('antenas', 'App\\Models\\Antena', ['codigo_patrimonio', 'tipo_sinal'], 'Antenas')
                ->cluster(42, 13)->recordAction('Editar antena', '/admin/antenas/{id}/edit'),
            $this->pointLayer('equipamentos', 'App\\Models\\EquipamentoInfraestrutura', ['nome', 'tipo'], 'Equipamentos')
                ->cluster(42, 13)->recordAction('Editar equipamento', '/admin/equipamento-infraestruturas/{id}/edit'),
        ];
        $building = $this->buildingLayer();
        if ($building) $layers[] = $building;
        return $layers;
    }

    protected function energyLayers(): array
    {
        return [
            $this->lineLayer('cabeamentos', 'App\\Models\\Cabeamento', 'geojson', ['nome', 'tipo_cabo', 'capacidade'], 'Rede elétrica')
                ->colorByCategory('tipo_cabo', ['#06b6d4', '#facc15', '#ef4444', '#3b82f6'], ['fibra_optica', 'fibra_backbone', 'eletrico_alta_tensao', 'outro']),
            $this->pointLayer('postes', 'App\\Models\\Poste', ['codigo_patrimonio', 'possui_iluminacao'], 'Postes')->cluster(),
            $this->pointLayer('equipamentos', 'App\\Models\\EquipamentoInfraestrutura', ['nome', 'tipo'], 'Equipamentos')->cluster(),
        ];
    }

    protected function internetLayers(): array
    {
        return [
            $this->pointLayer('antenas', 'App\\Models\\Antena', ['codigo_patrimonio', 'tipo_sinal', 'estado_conservacao'], 'Antenas')->cluster(),
            $this->lineLayer('cabeamentos', 'App\\Models\\Cabeamento', 'geojson', ['nome', 'tipo_cabo', 'capacidade'], 'Cabeamentos')
                ->colorByCategory('tipo_cabo', ['#06b6d4', '#facc15', '#ef4444', '#3b82f6'], ['fibra_optica', 'fibra_backbone', 'eletrico_alta_tensao', 'outro']),
        ];
    }

    protected function trafficLayers(): array
    {
        return [$this->lineLayer('vias', 'App\\Models\\ViaTransito', 'geojson', ['nome', 'nivel_congestionamento', 'velocidade_media', 'volume_veiculos'], 'Vias de trânsito')
            ->colorByCategory('nivel_congestionamento', ['#22c55e', '#eab308', '#f97316', '#ef4444'], ['livre', 'moderado', 'intenso', 'parado'])
            ->flowDirection('direcao_fluxo')
            ->recordAction('Editar via', '/admin/via-transitos/{id}/edit')];
    }

    protected function query(string $model): \Illuminate\Database\Eloquent\Builder
    {
        abort_unless(class_exists($model), 404, 'Modelo geoespacial não disponível.');
        return $model::query();
    }
}
