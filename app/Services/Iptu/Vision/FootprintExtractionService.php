<?php

namespace App\Services\Iptu\Vision;

use App\Models\Iptu\Building;
use App\Models\Iptu\BuildingDetection;
use App\Models\Iptu\ImageryAcquisition;
use Illuminate\Support\Facades\DB;

class FootprintExtractionService
{
    /**
     * Registra detecções de telhados/footprints extraídas por visão computacional,
     * comparando com a base consolidada para identificar construções ausentes do OSM.
     *
     * @param  array<int, array<string, mixed>>  $detections
     * @return array<string, int>
     */
    public function ingestDetections(
        ?ImageryAcquisition $acquisition,
        array $detections,
        string $detectorName = 'building_footprint_cv',
        string $detectorVersion = '1.0',
    ): array {
        $stats = ['total' => 0, 'missing_from_osm' => 0, 'matched_existing' => 0, 'needs_review' => 0];
        $isPgsql = DB::getDriverName() === 'pgsql';
        $lowConfidence = (float) config('data_sources.iptu.consolidation.low_confidence_threshold', 0.60);

        foreach ($detections as $item) {
            $geometry = $item['geometry'] ?? null;
            if (! $geometry) {
                continue;
            }
            if (($geometry['type'] ?? null) === 'Polygon') {
                $geometry = ['type' => 'MultiPolygon', 'coordinates' => [$geometry['coordinates']]];
            }

            $stats['total']++;
            $geojson = json_encode($geometry, JSON_THROW_ON_ERROR);
            $confidence = (float) ($item['confidence'] ?? 0.5);
            $matchedBuildingId = $this->findIntersectingBuildingId($geojson, $isPgsql);
            $isMissingFromOsm = $matchedBuildingId === null || ! $this->hasOsmOrigin($matchedBuildingId);
            $status = $confidence < $lowConfidence ? 'necessita_revisao' : 'detectada_automaticamente';

            $detection = BuildingDetection::create([
                'imagery_acquisition_id' => $acquisition?->id,
                'building_id' => $matchedBuildingId,
                'detector_name' => $detectorName,
                'detector_version' => $detectorVersion,
                'confidence' => $confidence,
                'area_m2' => isset($item['area_m2']) ? (float) $item['area_m2'] : null,
                'estimated_roof_shape' => $item['roof_shape'] ?? null,
                'estimated_roof_material' => $item['roof_material'] ?? null,
                'validation_status' => $status,
                'is_missing_from_osm' => $isMissingFromOsm,
                'attributes' => $item['attributes'] ?? [],
            ]);

            if ($isPgsql) {
                DB::update("UPDATE {$detection->getTable()} SET geometry = ST_Multi(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)) WHERE id = ?", [$geojson, $detection->id]);
            } else {
                DB::table($detection->getTable())->where('id', $detection->id)->update(['geometry' => $geojson]);
            }

            if ($isMissingFromOsm) {
                $stats['missing_from_osm']++;
            }
            if ($matchedBuildingId !== null) {
                $stats['matched_existing']++;
            }
            if ($status === 'necessita_revisao') {
                $stats['needs_review']++;
            }
        }

        return $stats;
    }

    private function findIntersectingBuildingId(string $geojson, bool $isPgsql): ?int
    {
        if (! $isPgsql) {
            return null;
        }

        $row = DB::selectOne(
            'SELECT id FROM iptu.buildings WHERE geometry IS NOT NULL AND ST_Intersects(geometry, ST_SetSRID(ST_GeomFromGeoJSON(?), 4326)) LIMIT 1',
            [$geojson]
        );

        return $row ? (int) $row->id : null;
    }

    private function hasOsmOrigin(int $buildingId): bool
    {
        $b = Building::query()->find($buildingId);

        return $b && ($b->data_origin === 'osm' || $b->osm_building_id !== null);
    }
}
