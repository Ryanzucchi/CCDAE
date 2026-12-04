<?php

namespace App\Services\Iptu\Sources;

use App\Services\Iptu\Sources\Contracts\IptuBuildingSourceInterface;
use App\Services\Osm\BuildingGeometryFactory;
use App\Services\Osm\BuildingHeightResolver;
use App\Services\Osm\OverpassBuildingProvider;

class OsmBuildingSourceAdapter implements IptuBuildingSourceInterface
{
    public function __construct(
        private readonly OverpassBuildingProvider $overpass,
        private readonly BuildingGeometryFactory $geometries,
        private readonly BuildingHeightResolver $heights,
    ) {}

    public function providerName(): string
    {
        return 'osm';
    }

    public function fetchByBbox(array $bbox, array $options = []): array
    {
        $elements = $this->overpass->buildingsForBbox($bbox);
        $normalized = [];

        foreach ($elements as $element) {
            $geometry = $this->geometries->fromElement($element);
            if (! $geometry) {
                continue;
            }

            $tags = $element['tags'] ?? [];
            $resolved = $this->heights->resolve($tags);

            $normalized[] = [
                'provider' => 'osm',
                'source_id' => ($element['type'] ?? 'way').':'.($element['id'] ?? ''),
                'source_release' => null,
                'geometry' => $geometry,
                'height_m' => $resolved['height'],
                'floors_count' => $resolved['building_levels'] !== null ? (int) round($resolved['building_levels']) : null,
                'typology' => $tags['building'] ?? null,
                'roof_shape' => $tags['roof:shape'] ?? null,
                'roof_material' => $tags['roof:material'] ?? null,
                'confidence' => 0.85,
                'raw_attributes' => $tags,
            ];
        }

        return $normalized;
    }
}
