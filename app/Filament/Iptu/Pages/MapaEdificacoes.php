<?php

namespace App\Filament\Iptu\Pages;

use App\Models\Distrito;
use App\Models\Iptu\Building;
use App\Models\Iptu\BuildingValidation;
use App\Models\Iptu\ImageryAcquisition;
use App\Models\Iptu\Property;
use App\Services\Iptu\Library3D\BuildingLibraryMapperService;
use App\Services\Iptu\Procedural\ArchitecturalFamilyRegistry;
use App\Services\Iptu\Procedural\ProceduralBuildingGenerator;
use Dotswan\MapPicker\Fields\Map;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Component;

class MapaEdificacoes extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-map';

    protected static ?string $navigationLabel = 'Mapa Digital Twin';

    protected static ?string $title = 'Mapa de Edificações e Digital Twin 3D';

    protected static ?int $navigationSort = 10;

    protected string $view = 'filament.iptu.pages.mapa-edificacoes';

    protected function getHeaderActions(): array
    {
        $center = $this->mapCenter;
        $families = array_combine(
            array_keys((new ArchitecturalFamilyRegistry)->all()),
            array_keys((new ArchitecturalFamilyRegistry)->all())
        );

        return [
            Action::make('criarCasaLote')
                ->label('Cadastrar Casa / Lote')
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->modalHeading('Cadastrar Nova Casa / Edificação no Mapa')
                ->modalWidth('5xl')
                ->schema([
                    Grid::make(3)->components([
                        TextInput::make('address')
                            ->label('Endereço / Rua')
                            ->placeholder('Ex: Rua das Flores, 120')
                            ->suffixAction(
                                Action::make('searchAddressMap')
                                    ->icon('heroicon-m-magnifying-glass')
                                    ->label('Buscar')
                                    ->action(function ($state, callable $set, callable $get, Component $livewire): void {
                                        if (! $state) {
                                            return;
                                        }
                                        try {
                                            $response = Http::withHeaders(['User-Agent' => 'CCDAE-IPTU/1.0'])
                                                ->timeout(8)
                                                ->get('https://nominatim.openstreetmap.org/search', [
                                                    'q' => $state.', Cáceres, MT',
                                                    'format' => 'json',
                                                    'limit' => 1,
                                                ]);
                                            if ($response->successful() && ! empty($response->json())) {
                                                $data = $response->json()[0];
                                                $loc = $get('location') ?? [];
                                                $loc['lat'] = (float) $data['lat'];
                                                $loc['lng'] = (float) $data['lon'];
                                                $set('location', $loc);
                                                $livewire->dispatch('refreshMap');
                                            }
                                        } catch (\Throwable) {
                                        }
                                    })
                            ),
                        TextInput::make('neighborhood')
                            ->label('Bairro')
                            ->maxLength(120),
                        TextInput::make('cadastral_code')
                            ->label('Inscrição Cadastral / Lote (opcional)')
                            ->maxLength(80),
                        Select::make('typology')
                            ->label('Tipologia')
                            ->options([
                                'residencial' => 'Residencial',
                                'comercial' => 'Comercial',
                                'hotelaria' => 'Hotelaria',
                                'institucional' => 'Institucional',
                                'industrial' => 'Industrial',
                            ])
                            ->default('residencial')
                            ->required(),
                        Select::make('architectural_family')
                            ->label('Família Arquitetônica')
                            ->options($families)
                            ->default('residencial_terrea')
                            ->required(),
                        TextInput::make('floors_count')
                            ->label('Pavimentos')
                            ->numeric()
                            ->minValue(1)
                            ->default(1),
                        TextInput::make('estimated_height_m')
                            ->label('Altura (m)')
                            ->numeric()
                            ->minValue(2)
                            ->default(3.5),
                        Select::make('roof_shape')
                            ->label('Telhado')
                            ->options([
                                'pitched' => 'Inclinado (duas águas)',
                                'flat' => 'Cobertura plana (laje)',
                            ])
                            ->default('pitched'),
                        Checkbox::make('gerar_3d')
                            ->label('Gerar modelo 3D (GLB) agora')
                            ->default(true),
                        Checkbox::make('sobrescrever_lote')
                            ->label('Sobrescrever lote existente (se houver sobreposição/inscrição)')
                            ->default(false),
                    ]),
                    Hidden::make('geojson')
                        ->required()
                        ->rule(function () {
                            return function (string $attribute, $value, \Closure $fail): void {
                                if (! $value) {
                                    $fail('Desenhe e feche o polígono ou retângulo da casa/lote no mapa.');
                                }
                            };
                        })
                        ->dehydrated(),
                    Map::make('location')
                        ->label('Desenhe o contorno da casa ou lote no mapa (Polígono ou Retângulo)')
                        ->columnSpanFull()
                        ->defaultLocation(latitude: $center['lat'], longitude: $center['lng'])
                        ->zoom(16)
                        ->afterStateUpdated(function ($state, callable $set): void {
                            if (! empty($state['geojson'])) {
                                $geo = $state['geojson'];
                                if (($geo['type'] ?? null) === 'FeatureCollection') {
                                    $geo = $geo['features'][0]['geometry'] ?? $geo;
                                } elseif (($geo['type'] ?? null) === 'Feature') {
                                    $geo = $geo['geometry'] ?? $geo;
                                }
                                $set('geojson', $geo);
                            } else {
                                $set('geojson', null);
                            }
                        })
                        ->clickable(false)
                        ->showMarker(false)
                        ->showFullscreenControl(true)
                        ->showZoomControl(true)
                        ->geoMan(true)
                        ->geoManEditable(true)
                        ->geoManPosition('topleft')
                        ->drawPolygon(true)
                        ->drawRectangle(true)
                        ->drawCircle(false)
                        ->drawPolyline(false)
                        ->drawCircleMarker(false)
                        ->drawText(false)
                        ->editPolygon(true)
                        ->deleteLayer(true),
                    ViewField::make('modal_buildings_injector')
                        ->view('filament.iptu.views.modal-buildings-injector')
                        ->hiddenLabel()
                        ->columnSpanFull(),
                ])
                ->action(function (array $data, ProceduralBuildingGenerator $generator): void {
                    $geometry = $data['geojson'];
                    if (($geometry['type'] ?? null) === 'Polygon') {
                        $geometry = ['type' => 'MultiPolygon', 'coordinates' => [$geometry['coordinates']]];
                    }
                    $geojsonStr = json_encode($geometry, JSON_THROW_ON_ERROR);
                    $isPgsql = DB::getDriverName() === 'pgsql';

                    $distritoId = null;
                    $area = null;
                    $perimeter = null;
                    $centroid = null;

                    if ($isPgsql) {
                        $metrics = DB::selectOne(
                            'SELECT ST_Area(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)::geography) AS area_m2, ST_Perimeter(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)::geography) AS perimeter_m, ST_X(ST_Centroid(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326))) AS lng, ST_Y(ST_Centroid(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326))) AS lat',
                            [$geojsonStr, $geojsonStr, $geojsonStr, $geojsonStr]
                        );
                        $area = round((float) ($metrics->area_m2 ?? 0), 2);
                        $perimeter = round((float) ($metrics->perimeter_m ?? 0), 2);
                        $centroid = [$metrics->lng ?? null, $metrics->lat ?? null];

                        $distRow = DB::selectOne(
                            'SELECT id FROM geo.distritos WHERE geom IS NOT NULL AND ST_Intersects(geom, ST_Centroid(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326))) LIMIT 1',
                            [$geojsonStr]
                        );
                        $distritoId = $distRow?->id;
                    }

                    $existingBuilding = null;
                    if (! empty($data['cadastral_code'])) {
                        $existingProp = Property::query()->where('cadastral_code', $data['cadastral_code'])->first();
                        if ($existingProp) {
                            $existingBuilding = Building::query()->where('property_id', $existingProp->id)->first();
                        }
                    }
                    if (! $existingBuilding && $isPgsql) {
                        $overlap = DB::selectOne(
                            'SELECT id FROM iptu.buildings WHERE geometry IS NOT NULL AND ST_Intersects(geometry, ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)) LIMIT 1',
                            [$geojsonStr]
                        );
                        if ($overlap) {
                            $existingBuilding = Building::query()->find($overlap->id);
                        }
                    }

                    if ($existingBuilding && empty($data['sobrescrever_lote'])) {
                        Notification::make()
                            ->title("Lote/edificação já existe ({$existingBuilding->internal_code}).")
                            ->body('Marque "Sobrescrever lote existente" para substituir o lote anterior.')
                            ->warning()
                            ->send();

                        return;
                    }

                    $property = null;
                    if (! empty($data['cadastral_code'])) {
                        $property = Property::query()->updateOrCreate(
                            ['cadastral_code' => $data['cadastral_code']],
                            [
                                'distrito_id' => $distritoId,
                                'neighborhood' => $data['neighborhood'] ?? null,
                                'address' => $data['address'] ?? null,
                                'parcel_area_m2' => $area,
                                'data_origin' => 'manual',
                                'confidence' => 1.0,
                            ]
                        );
                        if ($isPgsql) {
                            DB::update('UPDATE iptu.properties SET geometry = ST_Multi(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)) WHERE id = ?', [$geojsonStr, $property->id]);
                        }
                    }

                    $attrs = [
                        'property_id' => $property?->id ?? $existingBuilding?->property_id,
                        'distrito_id' => $distritoId,
                        'neighborhood' => $data['neighborhood'] ?? null,
                        'address' => $data['address'] ?? null,
                        'footprint_area_m2' => $area,
                        'perimeter_m' => $perimeter,
                        'estimated_height_m' => (float) ($data['estimated_height_m'] ?? 3.5),
                        'floors_count' => (int) ($data['floors_count'] ?? 1),
                        'typology' => $data['typology'] ?? 'residencial',
                        'architectural_family' => $data['architectural_family'] ?? 'residencial_terrea',
                        'roof_shape' => $data['roof_shape'] ?? 'pitched',
                        'data_origin' => 'manual',
                        'height_origin' => 'manual',
                        'acquired_at' => now(),
                        'confidence' => 1.0,
                        'validation_status' => 'validada',
                        'processing_status' => 'pendente',
                    ];

                    $building = $existingBuilding
                        ? tap($existingBuilding)->update($attrs)
                        : Building::create($attrs + ['internal_code' => 'IPTU-MAN-'.Str::upper(Str::random(7))]);

                    if ($isPgsql) {
                        DB::update('UPDATE iptu.buildings SET geometry = ST_Multi(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)) WHERE id = ?', [$geojsonStr, $building->id]);
                    } else {
                        DB::table($building->getTable())->where('id', $building->id)->update(['geometry' => $geojsonStr]);
                    }

                    BuildingValidation::create([
                        'building_id' => $building->id,
                        'user_id' => auth()->id(),
                        'previous_status' => null,
                        'new_status' => 'validada',
                        'validation_type' => 'manual',
                        'notes' => 'Cadastro manual via Mapa Digital Twin',
                    ]);

                    if (! empty($data['gerar_3d'])) {
                        $generator->generate($building, auth()->id());
                    }

                    $this->dispatch('iptu-building-created', [
                        'id' => $building->id,
                        'lng' => $centroid[0] ?? null,
                        'lat' => $centroid[1] ?? null,
                    ]);

                    Notification::make()
                        ->title("Casa/Lote {$building->internal_code} cadastrado com sucesso!")
                        ->success()
                        ->send();
                }),
        ];
    }

    public function getDistritosProperty(): array
    {
        return Distrito::query()->orderBy('nome')->pluck('nome', 'id')->all();
    }

    /** @return array{lat: float, lng: float} */
    public function getMapCenterProperty(): array
    {
        $avg = Distrito::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->selectRaw('AVG(latitude) as lat, AVG(longitude) as lng')
            ->first();

        if ($avg && $avg->lat !== null && $avg->lng !== null) {
            return ['lat' => (float) $avg->lat, 'lng' => (float) $avg->lng];
        }

        return [
            'lat' => (float) config('maps.center.latitude', -16.0714),
            'lng' => (float) config('maps.center.longitude', -57.6789),
        ];
    }

    /** @return array<int, array{0: float, 1: float}> */
    public function getDistrictCoordinatesProperty(): array
    {
        return Distrito::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get(['id', 'latitude', 'longitude'])
            ->mapWithKeys(fn ($d) => [$d->id => [(float) $d->longitude, (float) $d->latitude]])
            ->all();
    }

    public function getAcquisitionsProperty(): array
    {
        $titilerBase = rtrim((string) config('data_sources.iptu.imagery.titiler_url', '/titiler'), '/');

        return ImageryAcquisition::query()
            ->with(['source:id,name,code', 'assets'])
            ->whereIn('status', ['concluido', 'catalogada'])
            ->latest('id')
            ->limit(30)
            ->get()
            ->map(function ($a) use ($titilerBase) {
                $cogAsset = $a->assets->firstWhere('role', 'cog');
                $url = $cogAsset?->titiler_url;
                if (! $url) {
                    $downloadUrl = data_get($a->metadata, 'download_url');
                    if ($downloadUrl) {
                        $extra = strtolower((string) $a->sensor) === 'uav' ? '&rescale=0,170&colormap_name=viridis' : '';
                        $url = "{$titilerBase}/cog/tiles/WebMercatorQuad/{z}/{x}/{y}.png?url=".urlencode($downloadUrl).$extra;
                    }
                }

                return [
                    'id' => $a->id,
                    'label' => '#'.$a->id.' '.($a->source?->name ?? 'Imagem').' ('.($a->sensor ?? '-').')',
                    'titiler_url' => $url,
                    'bbox' => $a->bbox,
                    'meta' => trim(implode(' · ', array_filter([
                        $a->source?->name,
                        $a->sensor,
                        $a->spatial_resolution_m ? number_format((float) $a->spatial_resolution_m, 3, ',', '.').' m/px' : null,
                        $a->captured_at?->format('d/m/Y'),
                        $cogAsset ? 'COG Local' : 'COG Remoto',
                    ]))),
                ];
            })
            ->filter(fn ($item) => ! empty($item['titiler_url']))
            ->values()
            ->all();
    }
}
