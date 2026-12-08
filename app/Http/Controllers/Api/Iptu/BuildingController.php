<?php

namespace App\Http\Controllers\Api\Iptu;

use App\Http\Controllers\Controller;
use App\Models\Iptu\Building;
use App\Models\Iptu\BuildingValidation;
use App\Services\Geo\BoundingBox;
use App\Services\Iptu\Procedural\ProceduralBuildingGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BuildingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Building::query()
            ->with(['property:id,cadastral_code,address,parcel_area_m2', 'model3d:id,building_id,model_code,architectural_family,current_version,lod1_path,lod2_path,lod3_path'])
            ->when($request->filled('distrito_id'), fn ($q) => $q->where('distrito_id', (int) $request->input('distrito_id')))
            ->when($request->filled('typology'), fn ($q) => $q->where('typology', (string) $request->input('typology')))
            ->when($request->filled('data_origin'), fn ($q) => $q->where('data_origin', (string) $request->input('data_origin')))
            ->when($request->filled('validation_status'), fn ($q) => $q->where('validation_status', (string) $request->input('validation_status')))
            ->when($request->has('has_3d_model') && $request->input('has_3d_model') !== '', fn ($q) => $q->where('has_3d_model', filter_var($request->input('has_3d_model'), FILTER_VALIDATE_BOOLEAN)))
            ->when($request->filled('q'), function ($q) use ($request): void {
                $term = '%'.trim((string) $request->input('q')).'%';
                $q->where(fn ($sub) => $sub->where('internal_code', 'like', $term)->orWhere('address', 'like', $term)->orWhere('neighborhood', 'like', $term));
            })
            ->orderByDesc('id');

        return response()->json($query->paginate(min(100, max(10, (int) $request->input('per_page', 25)))));
    }

    public function show(int $id): JsonResponse
    {
        $query = Building::query()->with(['property', 'distrito:id,nome,cidade', 'sources', 'matches', 'model3d.versions', 'detections', 'validations.user:id,name']);

        if (DB::getDriverName() === 'pgsql') {
            $query->select(['*'])
                ->selectRaw('ST_AsGeoJSON(geometry)::json AS geometry_geojson')
                ->selectRaw('ST_Y(ST_Centroid(geometry)) AS centroid_lat')
                ->selectRaw('ST_X(ST_Centroid(geometry)) AS centroid_lng');
        }

        $building = $query->findOrFail($id);

        $distritoNome = $building->distrito?->nome;
        $cidade = $building->distrito?->cidade;

        if (! $distritoNome && DB::getDriverName() === 'pgsql' && $building->geometry_geojson) {
            $spatialDistrict = DB::selectOne(
                'SELECT d.nome, d.cidade FROM geo.distritos d, iptu.buildings b WHERE b.id = ? AND d.geom IS NOT NULL AND b.geometry IS NOT NULL AND ST_Intersects(d.geom, ST_Centroid(b.geometry)) LIMIT 1',
                [$building->id]
            );
            if ($spatialDistrict) {
                $distritoNome = $spatialDistrict->nome;
                $cidade = $spatialDistrict->cidade;
            }
        }

        return response()->json([
            'building' => $building,
            'location' => [
                'distrito' => $distritoNome,
                'cidade' => $cidade,
                'lat' => $building->centroid_lat ?? null,
                'lng' => $building->centroid_lng ?? null,
            ],
            'activities' => $building->activities()->latest()->limit(20)->get(['id', 'description', 'event', 'properties', 'causer_id', 'created_at']),
        ]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $building = Building::query()->findOrFail($id);

        $validated = $request->validate([
            'estimated_height_m' => ['nullable', 'numeric', 'min:1', 'max:300'],
            'floors_count' => ['nullable', 'integer', 'min:1', 'max:100'],
            'typology' => ['nullable', 'string', 'max:60'],
            'architectural_family' => ['nullable', 'string', 'max:60'],
            'roof_shape' => ['nullable', 'string', 'max:50'],
            'roof_material' => ['nullable', 'string', 'max:50'],
            'validation_status' => ['nullable', 'in:pendente,detectada_automaticamente,validada,rejeitada,necessita_revisao'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'geometry' => ['nullable', 'array'],
        ]);

        $previousStatus = $building->validation_status;
        $origins = $building->attribute_origins ?? [];
        $changes = [];

        foreach (['estimated_height_m', 'floors_count', 'typology', 'architectural_family', 'roof_shape', 'roof_material', 'validation_status'] as $field) {
            if (array_key_exists($field, $validated) && $validated[$field] !== $building->{$field}) {
                $changes[$field] = ['old' => $building->{$field}, 'new' => $validated[$field]];
                $building->{$field} = $validated[$field];
                $origins[$field === 'estimated_height_m' ? 'height' : $field] = 'manual';
            }
        }

        if (! empty($validated['estimated_height_m'])) {
            $building->height_origin = 'manual';
        }
        $building->data_origin = 'manual';
        $building->attribute_origins = $origins;
        $building->save();

        if (! empty($validated['geometry'])) {
            $geojson = json_encode($validated['geometry'], JSON_THROW_ON_ERROR);
            if (DB::getDriverName() === 'pgsql') {
                DB::update(
                    'UPDATE iptu.buildings SET geometry = ST_Multi(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)), footprint_area_m2 = ST_Area(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)::geography), perimeter_m = ST_Perimeter(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)::geography) WHERE id = ?',
                    [$geojson, $geojson, $geojson, $building->id]
                );
            } else {
                DB::table($building->getTable())->where('id', $building->id)->update(['geometry' => $geojson]);
            }
            $changes['geometry'] = 'updated_manual';
        }

        BuildingValidation::create([
            'building_id' => $building->id,
            'user_id' => $request->user()?->id,
            'previous_status' => $previousStatus,
            'new_status' => $building->validation_status,
            'validation_type' => 'manual',
            'notes' => $validated['notes'] ?? null,
            'changes' => $changes,
        ]);

        return response()->json(['building' => $building->fresh()]);
    }

    public function geojson(Request $request): JsonResponse
    {
        $loadAll = $request->boolean('all');
        $bbox = BoundingBox::parse((string) $request->query('bbox', ''), 0.15);
        $includeLots = $request->boolean('include_lots') ? '1' : '0';
        $cacheKey = $loadAll
            ? 'iptu:geojson:all:v1'
            : 'iptu:geojson:v2:'.$includeLots.':'.implode(',', array_map(fn ($v) => number_format((float) $v, 4, '.', ''), $bbox));

        $fc = Cache::remember($cacheKey, now()->addHours(6), function () use ($bbox, $request, $loadAll): array {
            $query = Building::query()->select(['id', 'internal_code', 'typology', 'estimated_height_m', 'floors_count', 'roof_shape', 'data_origin', 'has_3d_model']);
            if (! $loadAll) {
                $query->limit(6000);
            }

            if (DB::getDriverName() === 'pgsql') {
                $query->selectRaw('ST_AsGeoJSON(geometry)::json AS geometry_geojson')
                    ->whereNotNull('geometry');
                if (! $loadAll) {
                    $query->whereRaw('geometry && ST_MakeEnvelope(?, ?, ?, ?, 4326)', $bbox);
                }
            } else {
                $query->addSelect('geometry as geometry_geojson')->whereNotNull('geometry');
            }

            $features = [];

            if ($request->boolean('include_lots') && DB::getDriverName() === 'pgsql') {
                $blockRows = DB::select(
                    'SELECT id, block_code, neighborhood, ST_AsGeoJSON(geometry)::json AS geometry_geojson FROM iptu.blocks WHERE geometry IS NOT NULL AND geometry && ST_MakeEnvelope(?, ?, ?, ?, 4326) LIMIT 500',
                    $bbox
                );
                foreach ($blockRows as $blk) {
                    $geom = is_string($blk->geometry_geojson) ? json_decode($blk->geometry_geojson, true) : $blk->geometry_geojson;
                    if (! $geom) {
                        continue;
                    }
                    $features[] = [
                        'type' => 'Feature',
                        'id' => 'block-'.$blk->id,
                        'geometry' => $geom,
                        'properties' => [
                            'layer' => 'block',
                            'id' => $blk->id,
                            'internal_code' => $blk->block_code ?? ('Q-'.$blk->id),
                            'name' => $blk->neighborhood,
                        ],
                    ];
                }

                $propRows = DB::select(
                    'SELECT id, cadastral_code, neighborhood, parcel_area_m2, ST_AsGeoJSON(geometry)::json AS geometry_geojson FROM iptu.properties WHERE geometry IS NOT NULL AND geometry && ST_MakeEnvelope(?, ?, ?, ?, 4326) LIMIT 1000',
                    $bbox
                );
                foreach ($propRows as $prop) {
                    $geom = is_string($prop->geometry_geojson) ? json_decode($prop->geometry_geojson, true) : $prop->geometry_geojson;
                    if (! $geom) {
                        continue;
                    }
                    $features[] = [
                        'type' => 'Feature',
                        'id' => 'property-'.$prop->id,
                        'geometry' => $geom,
                        'properties' => [
                            'layer' => 'property',
                            'id' => $prop->id,
                            'cadastral_code' => $prop->cadastral_code,
                            'neighborhood' => $prop->neighborhood,
                            'parcel_area_m2' => $prop->parcel_area_m2,
                        ],
                    ];
                }
            }

            foreach ($query->get() as $row) {
                $geom = is_string($row->geometry_geojson) ? json_decode($row->geometry_geojson, true) : $row->geometry_geojson;
                if (! $geom) {
                    continue;
                }
                $features[] = [
                    'type' => 'Feature',
                    'id' => $row->id,
                    'geometry' => $geom,
                    'properties' => [
                        'layer' => 'building',
                        'id' => $row->id,
                        'internal_code' => $row->internal_code,
                        'typology' => $row->typology,
                        'estimated_height_m' => (float) ($row->estimated_height_m ?? 6),
                        'floors_count' => $row->floors_count,
                        'roof_shape' => $row->roof_shape,
                        'data_origin' => $row->data_origin,
                        'has_3d_model' => (bool) $row->has_3d_model,
                    ],
                ];
            }

            return ['type' => 'FeatureCollection', 'features' => $features];
        });

        return response()->json($fc)->header('Cache-Control', 'public, max-age=1800');
    }

    public function reconstruct(Request $request, int $id, ProceduralBuildingGenerator $generator): JsonResponse
    {
        $building = Building::query()->findOrFail($id);
        $model = $generator->generate($building, $request->user()?->id);

        return response()->json([
            'building' => $building->fresh(),
            'model3d' => $model->fresh(),
        ]);
    }

    public function calibrateOffset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'delta_lng' => ['required', 'numeric', 'min:-0.005', 'max:0.005'],
            'delta_lat' => ['required', 'numeric', 'min:-0.005', 'max:0.005'],
            'scope' => ['required', 'in:bbox,all'],
            'provider' => ['nullable', 'in:all,overture,osm,microsoft'],
            'bbox' => ['nullable', 'string'],
        ]);

        $dLng = (float) $validated['delta_lng'];
        $dLat = (float) $validated['delta_lat'];
        $provider = $validated['provider'] ?? 'all';
        $bbox = null;

        if ($validated['scope'] === 'bbox' && ! empty($validated['bbox'])) {
            $bbox = BoundingBox::parse($validated['bbox'], 1.0);
        }

        $affected = 0;
        if (DB::getDriverName() === 'pgsql') {
            $where = ["geometry IS NOT NULL", "data_origin != 'manual'"];
            $bindings = [$dLng, $dLat];

            if ($provider !== 'all') {
                $where[] = 'data_origin = ?';
                $bindings[] = $provider;
            }
            if ($bbox !== null) {
                $where[] = 'geometry && ST_MakeEnvelope(?, ?, ?, ?, 4326)';
                array_push($bindings, $bbox[0], $bbox[1], $bbox[2], $bbox[3]);
            }

            $sql = 'UPDATE iptu.buildings SET geometry = ST_Translate(geometry, ?, ?), updated_at = NOW() WHERE '.implode(' AND ', $where);
            $affected = DB::update($sql, $bindings);
        } else {
            $query = Building::query()->where('data_origin', '!=', 'manual');
            if ($provider !== 'all') {
                $query->where('data_origin', $provider);
            }
            $affected = $query->count();
        }

        $distanceMeters = round(hypot($dLng * 111320 * cos(deg2rad(-16.07)), $dLat * 110540), 2);

        activity()
            ->useLog('iptu_calibration')
            ->causedBy($request->user())
            ->withProperties([
                'delta_lng' => $dLng,
                'delta_lat' => $dLat,
                'distance_m' => $distanceMeters,
                'scope' => $validated['scope'],
                'provider' => $provider,
                'affected' => $affected,
            ])
            ->log("Calibração de offset espacial aplicada em {$affected} edificações ({$distanceMeters} m).");

        return response()->json([
            'affected' => $affected,
            'distance_m' => $distanceMeters,
            'delta_lng' => $dLng,
            'delta_lat' => $dLat,
        ]);
    }
}
