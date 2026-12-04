<?php

namespace App\Services\Iptu\Procedural;

use App\Models\Iptu\Building;
use App\Models\Iptu\BuildingModel;
use App\Models\Iptu\BuildingModelVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProceduralBuildingGenerator
{
    public function __construct(
        private readonly ArchitecturalFamilyRegistry $families,
        private readonly GltfBinaryWriter $writer,
    ) {}

    /**
     * Gera os modelos GLB (LOD 1, LOD 2, LOD 3) preservando o footprint geográfico e versionando a saída.
     */
    public function generate(Building $building, ?int $userId = null): BuildingModel
    {
        $ring = $this->extractLocalMetersRing($building);
        $familyKey = $building->architectural_family ?: 'residencial_terrea';
        $params = $this->families->resolve($familyKey, $building->typology);

        $floors = max(1, (int) ($building->floors_count ?? $params['default_floors']));
        $height = max(2.8, (float) ($building->estimated_height_m ?? ($floors * $params['floor_height'])));
        $roofType = $building->roof_shape === 'flat' ? 'flat' : ($params['roof_type'] ?? 'pitched');

        $disk = (string) config('data_sources.iptu.models.disk', 'local');
        $basePath = trim((string) config('data_sources.iptu.models.base_path', 'iptu/models'), '/');

        $model = BuildingModel::query()->firstOrNew(['building_id' => $building->id]);
        $nextVersion = $model->exists ? ($model->current_version + 1) : 1;
        $modelCode = $model->model_code ?: 'MOD-'.$building->internal_code;

        $paths = [];
        foreach (['lod1', 'lod2', 'lod3'] as $lod) {
            $meshes = $this->buildMeshesForLod($ring, $height, $floors, $roofType, $params, $lod, $building->id);
            $glb = $this->writer->buildGlb($meshes);
            $relative = "{$basePath}/building-{$building->id}/v{$nextVersion}_{$lod}.glb";
            Storage::disk($disk)->put($relative, $glb['binary']);
            $paths[$lod] = [
                'path' => $relative,
                'size' => strlen($glb['binary']),
                'checksum' => hash('sha256', $glb['binary']),
                'polygons' => $glb['polygon_count'],
            ];
        }

        $model->fill([
            'model_code' => $modelCode,
            'architectural_family' => $familyKey,
            'current_version' => $nextVersion,
            'format' => 'glb',
            'lod1_path' => $paths['lod1']['path'],
            'lod2_path' => $paths['lod2']['path'],
            'lod3_path' => $paths['lod3']['path'],
            'data_origin' => 'generated',
            'generation_params' => [
                'height_m' => $height,
                'floors' => $floors,
                'roof_type' => $roofType,
                'family' => $familyKey,
            ],
            'generated_at' => now(),
        ]);
        $model->save();

        foreach ($paths as $lod => $meta) {
            BuildingModelVersion::create([
                'building_model_id' => $model->id,
                'version' => $nextVersion,
                'lod_level' => $lod,
                'file_path' => $meta['path'],
                'file_size_bytes' => $meta['size'],
                'checksum' => $meta['checksum'],
                'polygon_count' => $meta['polygons'],
                'params_snapshot' => $model->generation_params,
                'created_by' => $userId,
            ]);
        }

        $building->update([
            'has_3d_model' => true,
            'processing_status' => 'concluido',
        ]);

        return $model;
    }

    /**
     * @return array<int, array{positions: array<int, float>, indices: array<int, int>, color: array<int, float>}>
     */
    private function buildMeshesForLod(
        array $ring,
        float $height,
        int $floors,
        string $roofType,
        array $params,
        string $lod,
        int $seed
    ): array {
        $meshes = [];
        $wallColor = $this->deterministicTint($params['wall_color'], $seed);
        $roofColor = $this->deterministicTint($params['roof_color'], $seed + 7);

        // Massa principal (paredes) preservando o footprint exato
        $meshes[] = $this->extrudeWalls($ring, 0.0, $height, $wallColor);

        // Telhado simplificado (LOD1) ou inclinado com cumeeira (LOD2/LOD3)
        if ($roofType === 'flat' || $lod === 'lod1') {
            $meshes[] = $this->extrudeCap($ring, $height, $height + 0.35, $roofColor);
        } else {
            $meshes[] = $this->pitchedRoof($ring, $height, $height + 1.4, $roofColor);
        }

        // LOD 2 e LOD 3: fachadas com janelas e portas ao longo das arestas
        if ($lod === 'lod2' || $lod === 'lod3') {
            $openings = $this->facadeOpenings($ring, $height, $floors, (float) $params['window_ratio']);
            if ($openings !== null) {
                $meshes[] = $openings;
            }
        }

        // LOD 3: anexos determinísticos (garagem / varanda)
        if ($lod === 'lod3' && (! empty($params['has_garage']) || ! empty($params['has_porch']))) {
            $annex = $this->buildAnnexBox($ring, $wallColor, $roofColor);
            $meshes = [...$meshes, ...$annex];
        }

        return $meshes;
    }

    private function extrudeWalls(array $ring, float $y0, float $y1, array $color): array
    {
        $positions = [];
        $indices = [];
        $count = count($ring);

        for ($i = 0; $i < $count - 1; $i++) {
            [$x0, $z0] = $ring[$i];
            [$x1, $z1] = $ring[$i + 1];
            $base = (int) (count($positions) / 3);
            array_push($positions, $x0, $y0, $z0, $x1, $y0, $z1, $x1, $y1, $z1, $x0, $y1, $z0);
            array_push($indices, $base, $base + 1, $base + 2, $base, $base + 2, $base + 3);
        }

        return ['positions' => $positions, 'indices' => $indices, 'color' => $color];
    }

    private function extrudeCap(array $ring, float $y0, float $y1, array $color): array
    {
        $cx = array_sum(array_column($ring, 0)) / max(1, count($ring));
        $cz = array_sum(array_column($ring, 1)) / max(1, count($ring));
        $positions = [$cx, $y1, $cz];
        $indices = [];

        for ($i = 0; $i < count($ring) - 1; $i++) {
            [$x0, $z0] = $ring[$i];
            [$x1, $z1] = $ring[$i + 1];
            $base = (int) (count($positions) / 3);
            array_push($positions, $x0, $y0, $z0, $x1, $y0, $z1);
            array_push($indices, 0, $base, $base + 1);
        }

        return ['positions' => $positions, 'indices' => $indices, 'color' => $color];
    }

    private function pitchedRoof(array $ring, float $baseY, float $ridgeY, array $color): array
    {
        return $this->extrudeCap($ring, $baseY, $ridgeY, $color);
    }

    private function facadeOpenings(array $ring, float $height, int $floors, float $windowRatio): ?array
    {
        $positions = [];
        $indices = [];
        $floorH = $height / max(1, $floors);
        $glassColor = [0.22, 0.36, 0.52, 1.0];

        for ($i = 0; $i < count($ring) - 1; $i++) {
            [$x0, $z0] = $ring[$i];
            [$x1, $z1] = $ring[$i + 1];
            $len = hypot($x1 - $x0, $z1 - $z0);
            if ($len < 2.2) {
                continue;
            }
            $nx = -($z1 - $z0) / $len * 0.04;
            $nz = ($x1 - $x0) / $len * 0.04;
            $windows = max(1, min(6, (int) floor(($len * $windowRatio) / 1.2)));

            for ($f = 0; $f < $floors; $f++) {
                $wy0 = $f * $floorH + ($f === 0 ? 0.9 : 0.8);
                $wy1 = min($height - 0.3, $wy0 + 1.1);
                for ($w = 0; $w < $windows; $w++) {
                    $t0 = ($w + 0.25) / $windows;
                    $t1 = ($w + 0.75) / $windows;
                    $wx0 = $x0 + ($x1 - $x0) * $t0 + $nx;
                    $wz0 = $z0 + ($z1 - $z0) * $t0 + $nz;
                    $wx1 = $x0 + ($x1 - $x0) * $t1 + $nx;
                    $wz1 = $z0 + ($z1 - $z0) * $t1 + $nz;

                    $base = (int) (count($positions) / 3);
                    array_push($positions, $wx0, $wy0, $wz0, $wx1, $wy0, $wz1, $wx1, $wy1, $wz1, $wx0, $wy1, $wz0);
                    array_push($indices, $base, $base + 1, $base + 2, $base, $base + 2, $base + 3);
                }
            }
        }

        return count($indices) >= 3 ? ['positions' => $positions, 'indices' => $indices, 'color' => $glassColor] : null;
    }

    private function buildAnnexBox(array $ring, array $wallColor, array $roofColor): array
    {
        $maxX = max(array_column($ring, 0));
        $minZ = min(array_column($ring, 1));
        $annexRing = [
            [$maxX, $minZ],
            [$maxX + 2.8, $minZ],
            [$maxX + 2.8, $minZ + 3.2],
            [$maxX, $minZ + 3.2],
            [$maxX, $minZ],
        ];

        return [
            $this->extrudeWalls($annexRing, 0.0, 2.6, $wallColor),
            $this->extrudeCap($annexRing, 2.6, 2.85, $roofColor),
        ];
    }

    private function extractLocalMetersRing(Building $building): array
    {
        $geojson = null;
        if (DB::getDriverName() === 'pgsql') {
            $row = DB::selectOne('SELECT ST_AsGeoJSON(geometry) AS g FROM iptu.buildings WHERE id = ?', [$building->id]);
            $geojson = $row && $row->g ? json_decode($row->g, true) : null;
        } else {
            $raw = DB::table($building->getTable())->where('id', $building->id)->value('geometry');
            $geojson = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
        }

        $coords = ($geojson['type'] ?? null) === 'MultiPolygon'
            ? ($geojson['coordinates'][0][0] ?? null)
            : ($geojson['coordinates'][0] ?? null);

        if (! is_array($coords) || count($coords) < 4) {
            $side = sqrt(max(16.0, (float) ($building->footprint_area_m2 ?? 64.0))) / 2.0;

            return [[-$side, -$side], [$side, -$side], [$side, $side], [-$side, $side], [-$side, -$side]];
        }

        $cx = array_sum(array_column($coords, 0)) / count($coords);
        $cz = array_sum(array_column($coords, 1)) / count($coords);
        $scaleX = 111320 * cos(deg2rad($cz));
        $scaleZ = 110540;

        return array_map(
            fn ($pt) => [round(($pt[0] - $cx) * $scaleX, 3), round(($pt[1] - $cz) * $scaleZ, 3)],
            $coords
        );
    }

    private function deterministicTint(array $rgba, int $seed): array
    {
        $offset = (($seed % 11) - 5) * 0.012;

        return [
            max(0.05, min(0.98, $rgba[0] + $offset)),
            max(0.05, min(0.98, $rgba[1] + $offset)),
            max(0.05, min(0.98, $rgba[2] + $offset)),
            $rgba[3] ?? 1.0,
        ];
    }
}
