<?php

namespace Tests\Unit\Iptu;

use App\Models\Iptu\Building;
use App\Models\Iptu\BuildingMatch;
use App\Models\Iptu\BuildingSource;
use App\Services\Iptu\BuildingConsolidationService;
use App\Services\Iptu\Sources\MicrosoftBuildingSource;
use App\Services\Iptu\Sources\OvertureBuildingSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuildingConsolidationAndSourcesTest extends TestCase
{
    use RefreshDatabase;

    public function test_overture_source_parses_geojson_and_builds_duckdb_query(): void
    {
        $source = new OvertureBuildingSource;
        $sql = $source->buildDuckDbQuery([-57.7, -16.1, -57.6, -16.0], '2025-11-19.0', 250, '/tmp/out.geojson');

        $this->assertStringContainsString('INSTALL spatial;', $sql);
        $this->assertStringContainsString('LOAD httpfs;', $sql);
        $this->assertStringContainsString('2025-11-19.0', $sql);

        $tmp = tempnam(sys_get_temp_dir(), 'ovt_');
        file_put_contents($tmp, json_encode([
            'type' => 'FeatureCollection',
            'features' => [[
                'type' => 'Feature',
                'id' => 'ovt-123',
                'properties' => ['class' => 'residential', 'height' => 7.5, 'num_floors' => 2],
                'geometry' => [
                    'type' => 'Polygon',
                    'coordinates' => [[[-57.68, -16.07], [-57.6799, -16.07], [-57.6799, -16.0699], [-57.68, -16.0699], [-57.68, -16.07]]],
                ],
            ]],
        ]));

        $items = $source->parseGeoJsonFile($tmp, '2025-11-19.0');
        @unlink($tmp);

        $this->assertCount(1, $items);
        $this->assertSame('overture', $items[0]['provider']);
        $this->assertSame(7.5, $items[0]['height_m']);
        $this->assertSame(2, $items[0]['floors_count']);
    }

    public function test_microsoft_source_parses_geojson_lines_filtered_by_bbox(): void
    {
        $source = new MicrosoftBuildingSource;
        $lineInside = json_encode([
            'type' => 'Feature',
            'properties' => ['confidence' => 0.91, 'height' => 4.2],
            'geometry' => ['type' => 'Polygon', 'coordinates' => [[[-57.68, -16.07], [-57.6799, -16.07], [-57.6799, -16.0699], [-57.68, -16.0699], [-57.68, -16.07]]]],
        ]);
        $lineOutside = json_encode([
            'type' => 'Feature',
            'properties' => ['confidence' => 0.91],
            'geometry' => ['type' => 'Polygon', 'coordinates' => [[[10.0, 10.0], [10.001, 10.0], [10.001, 10.001], [10.0, 10.001], [10.0, 10.0]]]],
        ]);

        $items = $source->parseFile($lineInside."\n".$lineOutside, [-57.7, -16.1, -57.6, -16.0], 'ms-v1', 100);

        $this->assertCount(1, $items);
        $this->assertSame('microsoft', $items[0]['provider']);
        $this->assertSame(0.91, $items[0]['confidence']);
    }

    public function test_consolidation_keeps_sources_separate_and_matches_overlapping_buildings(): void
    {
        $service = new BuildingConsolidationService;
        $polygon = ['type' => 'MultiPolygon', 'coordinates' => [[[[-57.68, -16.07], [-57.6799, -16.07], [-57.6799, -16.0699], [-57.68, -16.0699], [-57.68, -16.07]]]]];

        $dryStats = $service->consolidate([[
            'provider' => 'overture',
            'source_id' => 'ovt-1',
            'source_release' => '2025-11-19.0',
            'geometry' => $polygon,
            'height_m' => 6.0,
            'floors_count' => 2,
            'typology' => 'residential',
            'confidence' => 0.85,
            'raw_attributes' => [],
        ]], null, true);

        $this->assertSame(1, $dryStats['created_buildings']);
        $this->assertSame(0, Building::query()->count());

        $first = $service->consolidate([[
            'provider' => 'overture',
            'source_id' => 'ovt-1',
            'source_release' => '2025-11-19.0',
            'geometry' => $polygon,
            'height_m' => 6.0,
            'floors_count' => 2,
            'typology' => 'residential',
            'confidence' => 0.85,
            'raw_attributes' => [],
        ]]);

        $this->assertSame(1, $first['created_buildings']);

        $second = $service->consolidate([[
            'provider' => 'microsoft',
            'source_id' => 'ms-1',
            'source_release' => 'ms-v1',
            'geometry' => $polygon,
            'height_m' => null,
            'floors_count' => null,
            'typology' => null,
            'confidence' => 0.80,
            'raw_attributes' => [],
        ]]);

        $this->assertSame(1, $second['matched_auto']);
        $this->assertSame(1, Building::query()->count());
        $this->assertSame(2, BuildingSource::query()->count());
        $this->assertSame(2, BuildingMatch::query()->count());
    }
}
