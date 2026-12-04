<?php

namespace App\Services\Iptu\Sources;

use App\Services\Iptu\Sources\Contracts\IptuBuildingSourceInterface;
use App\Services\Osm\BuildingGeometryFactory;
use App\Services\Osm\GlobalBuildingAtlasProvider;

class GlobalBuildingAtlasSourceAdapter implements IptuBuildingSourceInterface
{
    public function __construct(
        private readonly GlobalBuildingAtlasProvider $atlas,
        private readonly BuildingGeometryFactory $geometries,
    ) {}

    public function providerName(): string
    {
        return 'global_building_atlas';
    }

    public function fetchByBbox(array $bbox, array $options = []): array
    {
        $elements = $this->atlas->buildingsForBbox($bbox);
        $normalized = [];

        foreach ($elements as $element) {
            $geometry = $this->geometries->fromElement($element);
            if (! $geometry) {
                continue;
            }

            $tags = $element['tags'] ?? [];
            $normalized[] = [
                'provider' => 'global_building_atlas',
                'source_id' => (string) ($element['source_id'] ?? $element['id']),
                'source_release' => 'ODbLPolygon',
                'geometry' => $geometry,
                'height_m' => null,
                'floors_count' => null,
                'typology' => $tags['building'] ?? null,
                'roof_shape' => null,
                'roof_material' => null,
                'confidence' => 0.72,
                'raw_attributes' => $tags,
            ];
        }

        return $normalized;
    }
}
