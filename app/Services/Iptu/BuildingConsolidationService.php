<?php

namespace App\Services\Iptu;

use App\Models\Iptu\Building;
use App\Models\Iptu\BuildingMatch;
use App\Models\Iptu\BuildingSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BuildingConsolidationService
{
    /**
     * Consolida lotes de edificações normalizadas de um provedor externo sem misturar as tabelas originais.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, int>
     */
    public function consolidate(array $items, ?int $distritoId = null, bool $dryRun = false): array
    {
        $stats = [
            'processed' => 0,
            'created_buildings' => 0,
            'matched_auto' => 0,
            'matched_review' => 0,
            'skipped' => 0,
        ];

        $isPgsql = DB::getDriverName() === 'pgsql';
        $maxDistM = (float) config('data_sources.iptu.consolidation.match_distance_meters', 15.0);
        $minIouAuto = (float) config('data_sources.iptu.consolidation.min_iou_auto_match', 0.45);
        $lowConfidence = (float) config('data_sources.iptu.consolidation.low_confidence_threshold', 0.60);

        foreach ($items as $item) {
            $geometry = $item['geometry'] ?? null;
            if (! $geometry || empty($item['provider']) || empty($item['source_id'])) {
                $stats['skipped']++;

                continue;
            }

            $stats['processed']++;
            $geojson = json_encode($geometry, JSON_THROW_ON_ERROR);
            $metrics = $this->computeGeometryMetrics($geometry, $geojson, $isPgsql);

            if ($dryRun) {
                $candidate = $this->findBestCandidate($geometry, $geojson, $metrics['area_m2'], $maxDistM, $isPgsql);
                if (! $candidate) {
                    $stats['created_buildings']++;
                } elseif ($candidate['iou_score'] >= $minIouAuto && $candidate['confidence'] >= $lowConfidence) {
                    $stats['matched_auto']++;
                } else {
                    $stats['matched_review']++;
                }

                continue;
            }

            DB::transaction(function () use ($item, $geojson, $geometry, $metrics, $distritoId, $maxDistM, $minIouAuto, $lowConfidence, $isPgsql, &$stats): void {
                $source = BuildingSource::query()->updateOrCreate(
                    ['provider' => $item['provider'], 'source_id' => $item['source_id']],
                    [
                        'source_release' => $item['source_release'] ?? null,
                        'area_m2' => $metrics['area_m2'],
                        'height_m' => $item['height_m'] ?? null,
                        'floors_count' => $item['floors_count'] ?? null,
                        'confidence' => $item['confidence'] ?? null,
                        'raw_attributes' => $item['raw_attributes'] ?? [],
                        'imported_at' => now(),
                    ]
                );

                $this->persistGeometry($source->getTable(), 'geometry', $source->id, $geojson, $isPgsql);

                $candidate = $this->findBestCandidate($geometry, $geojson, $metrics['area_m2'], $maxDistM, $isPgsql);

                if (! $candidate) {
                    $building = $this->createBuildingFromSource($item, $source, $metrics, $distritoId, $geojson, $isPgsql);
                    $source->update(['building_id' => $building->id]);
                    BuildingMatch::query()->updateOrCreate(
                        ['building_id' => $building->id, 'building_source_id' => $source->id],
                        [
                            'iou_score' => 1.0,
                            'distance_m' => 0.0,
                            'area_ratio' => 1.0,
                            'confidence' => $item['confidence'] ?? 0.80,
                            'match_status' => 'auto',
                            'comparison_metrics' => ['reason' => 'new_building_from_source'],
                        ]
                    );
                    $stats['created_buildings']++;

                    return;
                }

                /** @var Building $building */
                $building = Building::query()->findOrFail($candidate['building_id']);
                $source->update(['building_id' => $building->id]);

                $matchStatus = ($candidate['iou_score'] >= $minIouAuto && $candidate['confidence'] >= $lowConfidence)
                    ? 'auto'
                    : 'needs_review';

                BuildingMatch::query()->updateOrCreate(
                    ['building_id' => $building->id, 'building_source_id' => $source->id],
                    [
                        'iou_score' => $candidate['iou_score'],
                        'distance_m' => $candidate['distance_m'],
                        'area_ratio' => $candidate['area_ratio'],
                        'confidence' => $candidate['confidence'],
                        'match_status' => $matchStatus,
                        'comparison_metrics' => [
                            'source_area_m2' => $metrics['area_m2'],
                            'building_area_m2' => $building->footprint_area_m2,
                        ],
                    ]
                );

                $this->mergeMissingAttributes($building, $item);
                $stats[$matchStatus === 'auto' ? 'matched_auto' : 'matched_review']++;
            });
        }

        return $stats;
    }

    private function createBuildingFromSource(
        array $item,
        BuildingSource $source,
        array $metrics,
        ?int $distritoId,
        string $geojson,
        bool $isPgsql
    ): Building {
        $provider = $item['provider'];
        $height = $item['height_m'] ?? null;
        $floors = $item['floors_count'] ?? null;
        $estimatedHeight = $height ?? ($floors ? $floors * 3.0 : 6.0);

        $building = Building::create([
            'internal_code' => 'IPTU-'.strtoupper(substr($provider, 0, 3)).'-'.Str::upper(Str::random(8)),
            'distrito_id' => $distritoId,
            'external_source_id' => $item['source_id'],
            'footprint_area_m2' => $metrics['area_m2'],
            'perimeter_m' => $metrics['perimeter_m'],
            'estimated_height_m' => $estimatedHeight,
            'floors_count' => $floors,
            'typology' => $item['typology'] ?? null,
            'architectural_family' => $this->inferFamily($item['typology'] ?? null, $floors),
            'roof_shape' => $item['roof_shape'] ?? null,
            'roof_material' => $item['roof_material'] ?? null,
            'data_origin' => $provider,
            'height_origin' => $height !== null ? $provider : 'estimated',
            'acquired_at' => now(),
            'confidence' => $item['confidence'] ?? 0.75,
            'validation_status' => 'pendente',
            'processing_status' => 'pendente',
            'attribute_origins' => [
                'geometry' => $provider,
                'height' => $height !== null ? $provider : 'estimated',
                'floors_count' => $floors !== null ? $provider : 'estimated',
                'typology' => ! empty($item['typology']) ? $provider : 'estimated',
            ],
        ]);

        $this->persistGeometry($building->getTable(), 'geometry', $building->id, $geojson, $isPgsql);

        return $building;
    }

    private function mergeMissingAttributes(Building $building, array $item): void
    {
        $origins = $building->attribute_origins ?? [];
        $updates = [];

        if ($building->data_origin !== 'manual') {
            if ($building->floors_count === null && ! empty($item['floors_count'])) {
                $updates['floors_count'] = $item['floors_count'];
                $origins['floors_count'] = $item['provider'];
            }
            if (($building->height_origin === 'estimated' || $building->estimated_height_m === null) && ! empty($item['height_m'])) {
                $updates['estimated_height_m'] = $item['height_m'];
                $updates['height_origin'] = $item['provider'];
                $origins['height'] = $item['provider'];
            }
            if ($building->typology === null && ! empty($item['typology'])) {
                $updates['typology'] = $item['typology'];
                $origins['typology'] = $item['provider'];
            }
            if ($building->roof_shape === null && ! empty($item['roof_shape'])) {
                $updates['roof_shape'] = $item['roof_shape'];
                $origins['roof_shape'] = $item['provider'];
            }
            if ($building->roof_material === null && ! empty($item['roof_material'])) {
                $updates['roof_material'] = $item['roof_material'];
                $origins['roof_material'] = $item['provider'];
            }
        }

        if ($updates !== []) {
            $updates['attribute_origins'] = $origins;
            $building->update($updates);
        }
    }

    private function findBestCandidate(array $geometry, string $geojson, float $sourceAreaM2, float $maxDistM, bool $isPgsql): ?array
    {
        if ($isPgsql) {
            $row = DB::selectOne(
                <<<'SQL'
                WITH src AS (
                    SELECT ST_Multi(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)) AS geom
                )
                SELECT
                    b.id AS building_id,
                    ST_Distance(b.geometry::geography, src.geom::geography) AS distance_m,
                    CASE
                        WHEN ST_Area(ST_Union(b.geometry, src.geom)::geography) > 0
                        THEN ST_Area(ST_Intersection(b.geometry, src.geom)::geography) / ST_Area(ST_Union(b.geometry, src.geom)::geography)
                        ELSE 0
                    END AS iou_score,
                    CASE
                        WHEN COALESCE(b.footprint_area_m2, 0) > 0
                        THEN LEAST(?, b.footprint_area_m2) / GREATEST(?, b.footprint_area_m2)
                        ELSE 0
                    END AS area_ratio
                FROM iptu.buildings b, src
                WHERE b.geometry IS NOT NULL
                  AND (
                    ST_Intersects(b.geometry, src.geom)
                    OR ST_DWithin(b.geometry::geography, src.geom::geography, ?)
                  )
                ORDER BY iou_score DESC, distance_m ASC
                LIMIT 1
                SQL,
                [$geojson, $sourceAreaM2, $sourceAreaM2, $maxDistM]
            );

            if (! $row) {
                return null;
            }

            $iou = (float) $row->iou_score;
            $dist = (float) $row->distance_m;
            $areaRatio = (float) $row->area_ratio;
            $confidence = round(($iou * 0.65) + ($areaRatio * 0.25) + (max(0.0, 1.0 - ($dist / max(1.0, $maxDistM))) * 0.10), 4);

            return [
                'building_id' => (int) $row->building_id,
                'iou_score' => round($iou, 4),
                'distance_m' => round($dist, 2),
                'area_ratio' => round($areaRatio, 4),
                'confidence' => $confidence,
            ];
        }

        // Fallback em SQLite para testes automatizados
        $srcBbox = $this->bboxOf($geometry);
        if (! $srcBbox) {
            return null;
        }

        $best = null;
        foreach (Building::query()->whereNotNull('geometry')->get(['id', 'geometry', 'footprint_area_m2']) as $b) {
            $bGeom = is_string($b->geometry) ? json_decode($b->geometry, true) : $b->geometry;
            $bBbox = is_array($bGeom) ? $this->bboxOf($bGeom) : null;
            if (! $bBbox) {
                continue;
            }
            $iou = $this->bboxIou($srcBbox, $bBbox);
            if ($iou <= 0) {
                continue;
            }
            $bArea = (float) ($b->footprint_area_m2 ?: $sourceAreaM2);
            $areaRatio = $bArea > 0 ? min($sourceAreaM2, $bArea) / max($sourceAreaM2, $bArea) : 0.0;
            $confidence = round(($iou * 0.7) + ($areaRatio * 0.3), 4);
            if (! $best || $confidence > $best['confidence']) {
                $best = [
                    'building_id' => (int) $b->id,
                    'iou_score' => round($iou, 4),
                    'distance_m' => 0.0,
                    'area_ratio' => round($areaRatio, 4),
                    'confidence' => $confidence,
                ];
            }
        }

        return $best;
    }

    private function computeGeometryMetrics(array $geometry, string $geojson, bool $isPgsql): array
    {
        if ($isPgsql) {
            $row = DB::selectOne(
                'SELECT ST_Area(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)::geography) AS area_m2, ST_Perimeter(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)::geography) AS perimeter_m',
                [$geojson, $geojson]
            );

            return [
                'area_m2' => round((float) ($row->area_m2 ?? 0), 2),
                'perimeter_m' => round((float) ($row->perimeter_m ?? 0), 2),
            ];
        }

        $bbox = $this->bboxOf($geometry) ?? [0, 0, 0, 0];
        $widthM = abs($bbox[2] - $bbox[0]) * 111320 * cos(deg2rad(($bbox[1] + $bbox[3]) / 2));
        $heightM = abs($bbox[3] - $bbox[1]) * 110540;

        return [
            'area_m2' => round(max(1.0, $widthM * $heightM), 2),
            'perimeter_m' => round(max(4.0, 2 * ($widthM + $heightM)), 2),
        ];
    }

    private function persistGeometry(string $table, string $column, int $id, string $geojson, bool $isPgsql): void
    {
        if ($isPgsql) {
            DB::update("UPDATE {$table} SET {$column} = ST_Multi(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)) WHERE id = ?", [$geojson, $id]);
        } else {
            DB::table($table)->where('id', $id)->update([$column => $geojson]);
        }
    }

    private function inferFamily(?string $typology, ?int $floors): string
    {
        $t = strtolower((string) $typology);
        if (str_contains($t, 'industrial') || str_contains($t, 'warehouse')) {
            return 'industrial_galpao';
        }
        if (str_contains($t, 'commercial') || str_contains($t, 'retail') || str_contains($t, 'office')) {
            return 'comercial_loja';
        }
        if (str_contains($t, 'hotel')) {
            return 'hotelaria_hotel';
        }
        if (str_contains($t, 'school') || str_contains($t, 'hospital') || str_contains($t, 'public') || str_contains($t, 'civic')) {
            return 'institucional_publico';
        }
        if (($floors ?? 1) >= 2) {
            return 'residencial_sobrado';
        }

        return 'residencial_terrea';
    }

    private function bboxOf(array $geometry): ?array
    {
        $points = $this->flatten($geometry['coordinates'] ?? []);
        if (! $points) {
            return null;
        }

        return [
            min(array_column($points, 0)),
            min(array_column($points, 1)),
            max(array_column($points, 0)),
            max(array_column($points, 1)),
        ];
    }

    private function bboxIou(array $a, array $b): float
    {
        $ix1 = max($a[0], $b[0]);
        $iy1 = max($a[1], $b[1]);
        $ix2 = min($a[2], $b[2]);
        $iy2 = min($a[3], $b[3]);
        if ($ix2 <= $ix1 || $iy2 <= $iy1) {
            return 0.0;
        }
        $inter = ($ix2 - $ix1) * ($iy2 - $iy1);
        $areaA = max(1e-12, ($a[2] - $a[0]) * ($a[3] - $a[1]));
        $areaB = max(1e-12, ($b[2] - $b[0]) * ($b[3] - $b[1]));

        return $inter / ($areaA + $areaB - $inter);
    }

    private function flatten(array $coordinates): array
    {
        if (isset($coordinates[0], $coordinates[1]) && is_numeric($coordinates[0]) && is_numeric($coordinates[1])) {
            return [[(float) $coordinates[0], (float) $coordinates[1]]];
        }

        return array_merge(...array_map(fn ($item) => is_array($item) ? $this->flatten($item) : [], $coordinates));
    }
}
