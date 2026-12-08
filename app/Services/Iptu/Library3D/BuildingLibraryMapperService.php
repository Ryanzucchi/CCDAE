<?php

namespace App\Services\Iptu\Library3D;

use App\Models\Iptu\Building;
use App\Services\Iptu\Procedural\ArchitecturalFamilyRegistry;
use Illuminate\Support\Facades\DB;

/**
 * Mapeia edificações (iptu.buildings) para presets da Biblioteca 3D (Prédios Brasil / Kit Cidade),
 * calculando escala anisotrópica (esticamento X/Y/Z), rotação pelo envelope orientado PostGIS
 * e âncora geográfica persistida no banco para renderização instanciada em 60 FPS.
 */
class BuildingLibraryMapperService
{
    public function __construct(
        private readonly BuildingLibraryCatalog $catalog,
        private readonly ArchitecturalFamilyRegistry $families,
    ) {}

    /**
     * Mapeia todas as edificações (ou até $limit) calculando escala e rotação pelo footprint real.
     *
     * @return array{mapped: int, presets_used: array<string, int>}
     */
    public function mapBuildings(?int $limit = null, bool $onlyUnmapped = false): array
    {
        $presets = $this->indexPresets();
        if ($presets === []) {
            return ['mapped' => 0, 'presets_used' => []];
        }

        if (DB::getDriverName() === 'pgsql') {
            return $this->mapPostgresBatch($presets, $limit, $onlyUnmapped);
        }

        $query = Building::query()->when($onlyUnmapped, fn ($q) => $q->whereNull('library_model_id'));
        if ($limit !== null && $limit > 0) {
            $query->limit($limit);
        }

        $mapped = 0;
        $used = [];
        foreach ($query->get() as $building) {
            $presetId = $this->resolvePresetId($building->architectural_family, $building->typology, $building->floors_count, $building->footprint_area_m2);
            $dims = $presets[$presetId] ?? ['width' => 8.5, 'height' => 4.6, 'depth' => 6.5];
            $targetH = max(2.8, (float) ($building->estimated_height_m ?? (($building->floors_count ?? 1) * 3.0)));
            $side = max(4.0, sqrt(max(16.0, (float) ($building->footprint_area_m2 ?? 60.0))));

            $building->update([
                'library_model_id' => $presetId,
                'model_scale_x' => round(max(0.35, min(6.0, $side / $dims['width'])), 3),
                'model_scale_y' => round(max(0.40, min(8.0, $targetH / $dims['height'])), 3),
                'model_scale_z' => round(max(0.35, min(6.0, $side / $dims['depth'])), 3),
                'model_rotation_deg' => 0.0,
                'anchor_lng' => (float) config('maps.center.longitude', -57.6789),
                'anchor_lat' => (float) config('maps.center.latitude', -16.0714),
            ]);
            $used[$presetId] = ($used[$presetId] ?? 0) + 1;
            $mapped++;
        }

        return ['mapped' => $mapped, 'presets_used' => $used];
    }

    /**
     * @param  array<string, array{width: float, height: float, depth: float}>  $presets
     * @return array{mapped: int, presets_used: array<string, int>}
     */
    private function mapPostgresBatch(array $presets, ?int $limit, bool $onlyUnmapped): array
    {
        $limitSql = ($limit !== null && $limit > 0) ? ' LIMIT '.(int) $limit : '';
        $filterSql = $onlyUnmapped ? ' AND library_model_id IS NULL' : '';

        // Calcula envelope orientado em UTM 21S (31981), largura/profundidade em metros e ângulo em graus
        $rows = DB::select(<<<SQL
            WITH env AS (
                SELECT
                    id,
                    typology,
                    architectural_family,
                    floors_count,
                    estimated_height_m,
                    footprint_area_m2,
                    ST_X(ST_Centroid(geometry)) AS anchor_lng,
                    ST_Y(ST_Centroid(geometry)) AS anchor_lat,
                    ST_OrientedEnvelope(ST_Transform(geometry, 31981)) AS obb
                FROM iptu.buildings
                WHERE geometry IS NOT NULL {$filterSql}
                ORDER BY id
                {$limitSql}
            ),
            pts AS (
                SELECT
                    id,
                    typology,
                    architectural_family,
                    floors_count,
                    estimated_height_m,
                    footprint_area_m2,
                    anchor_lng,
                    anchor_lat,
                    ST_PointN(ST_ExteriorRing(obb), 1) AS p1,
                    ST_PointN(ST_ExteriorRing(obb), 2) AS p2,
                    ST_PointN(ST_ExteriorRing(obb), 3) AS p3
                FROM env
                WHERE GeometryType(obb) = 'POLYGON' AND ST_NPoints(ST_ExteriorRing(obb)) >= 4
            )
            SELECT
                id,
                typology,
                architectural_family,
                floors_count,
                estimated_height_m,
                footprint_area_m2,
                anchor_lng,
                anchor_lat,
                ST_Distance(p1, p2) AS edge_a,
                ST_Distance(p2, p3) AS edge_b,
                DEGREES(ST_Azimuth(p1, p2)) AS az_a,
                DEGREES(ST_Azimuth(p2, p3)) AS az_b
            FROM pts
        SQL);

        $mapped = 0;
        $used = [];

        foreach (array_chunk($rows, 500) as $chunk) {
            $casesModel = [];
            $casesSx = [];
            $casesSy = [];
            $casesSz = [];
            $casesRot = [];
            $casesLng = [];
            $casesLat = [];
            $ids = [];

            foreach ($chunk as $row) {
                $presetId = $this->resolvePresetId(
                    $row->architectural_family,
                    $row->typology,
                    $row->floors_count !== null ? (int) $row->floors_count : null,
                    $row->footprint_area_m2 !== null ? (float) $row->footprint_area_m2 : null
                );
                $dims = $presets[$presetId] ?? ['width' => 8.5, 'height' => 4.6, 'depth' => 6.5];

                $edgeA = max(2.5, (float) $row->edge_a);
                $edgeB = max(2.5, (float) $row->edge_b);
                // Alinha o maior lado com a largura (width) do modelo 3D
                if ($edgeA >= $edgeB) {
                    $wM = $edgeA;
                    $dM = $edgeB;
                    $rotDeg = (float) $row->az_a;
                } else {
                    $wM = $edgeB;
                    $dM = $edgeA;
                    $rotDeg = (float) $row->az_b;
                }
                $hM = max(2.8, (float) ($row->estimated_height_m ?? (($row->floors_count ?? 1) * 3.0)));

                $sx = round(max(0.35, min(6.0, $wM / $dims['width'])), 3);
                $sy = round(max(0.40, min(8.0, $hM / $dims['height'])), 3);
                $sz = round(max(0.35, min(6.0, $dM / $dims['depth'])), 3);
                $rot = round(fmod($rotDeg + 360.0, 180.0), 2);
                $lng = round((float) $row->anchor_lng, 7);
                $lat = round((float) $row->anchor_lat, 7);

                $id = (int) $row->id;
                $ids[] = $id;
                $quotedPreset = DB::getPdo()->quote($presetId);
                $casesModel[] = "WHEN {$id} THEN {$quotedPreset}";
                $casesSx[] = "WHEN {$id} THEN {$sx}";
                $casesSy[] = "WHEN {$id} THEN {$sy}";
                $casesSz[] = "WHEN {$id} THEN {$sz}";
                $casesRot[] = "WHEN {$id} THEN {$rot}";
                $casesLng[] = "WHEN {$id} THEN {$lng}";
                $casesLat[] = "WHEN {$id} THEN {$lat}";

                $used[$presetId] = ($used[$presetId] ?? 0) + 1;
                $mapped++;
            }

            if ($ids === []) {
                continue;
            }

            $idList = implode(',', $ids);
            DB::update(
                'UPDATE iptu.buildings SET '.
                'library_model_id = CASE id '.implode(' ', $casesModel).' END, '.
                'model_scale_x = CASE id '.implode(' ', $casesSx).' END, '.
                'model_scale_y = CASE id '.implode(' ', $casesSy).' END, '.
                'model_scale_z = CASE id '.implode(' ', $casesSz).' END, '.
                'model_rotation_deg = CASE id '.implode(' ', $casesRot).' END, '.
                'anchor_lng = CASE id '.implode(' ', $casesLng).' END, '.
                'anchor_lat = CASE id '.implode(' ', $casesLat).' END, '.
                'updated_at = NOW() '.
                "WHERE id IN ({$idList})"
            );
        }

        activity('iptu_3d_mapping')
            ->withProperties(['mapped' => $mapped, 'presets_used' => $used])
            ->log("Mapeamento 3D da Biblioteca aplicado em {$mapped} edificações.");

        return ['mapped' => $mapped, 'presets_used' => $used];
    }

    public function resolvePresetId(?string $family, ?string $typology, ?int $floors, ?float $areaM2): string
    {
        if ($family) {
            return $this->families->presetForFamily($family);
        }

        $typ = strtolower((string) $typology);
        $f = $floors ?? 1;
        $a = $areaM2 ?? 80.0;

        if ($typ === 'comercial') {
            return $f >= 3 ? 'pb_comercial_escritorio' : ($a > 220 ? 'pb_comercial_mercado' : 'pb_comercial_loja');
        }
        if ($typ === 'industrial') {
            return 'pb_industrial_galpao';
        }
        if ($typ === 'institucional') {
            return 'pb_institucional_escola';
        }
        if ($typ === 'hotelaria') {
            return 'pb_hotelaria_hotel';
        }

        if ($f >= 2) {
            return 'pb_residencial_sobrado';
        }

        return $a >= 140 ? 'pb_residencial_garagem' : 'pb_residencial_terrea';
    }

    /**
     * @return array<string, array{width: float, height: float, depth: float}>
     */
    private function indexPresets(): array
    {
        $map = [];
        foreach ($this->catalog->listModels(null, null, null, 'preset') as $item) {
            $id = $item['id'] ?? null;
            $d = $item['dimensions_m'] ?? null;
            if ($id && is_array($d)) {
                $map[$id] = [
                    'width' => max(1.0, (float) ($d['width'] ?? 8.0)),
                    'height' => max(1.0, (float) ($d['height'] ?? 4.5)),
                    'depth' => max(1.0, (float) ($d['depth'] ?? 6.5)),
                ];
            }
        }

        return $map;
    }
}
