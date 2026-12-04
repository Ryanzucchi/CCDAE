<?php

namespace Tests\Unit\Iptu;

use App\Jobs\Iptu\ClassifyBuilding;
use App\Models\Iptu\Building;
use App\Models\Iptu\BuildingDetection;
use App\Models\Iptu\ImageryAcquisition;
use App\Services\Iptu\Imagery\Cbers4aProvider;
use App\Services\Iptu\Imagery\ImageryService;
use App\Services\Iptu\Imagery\MunicipalOrthophotoProvider;
use App\Services\Iptu\Imagery\OpenAerialMapProvider;
use App\Services\Iptu\Imagery\Sentinel2Provider;
use App\Services\Iptu\Vision\FootprintExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ImageryAndVisionTest extends TestCase
{
    use RefreshDatabase;

    public function test_imagery_service_catalogs_openaerialmap_acquisitions(): void
    {
        Http::fake([
            'https://api.openaerialmap.org/meta*' => Http::response([
                'results' => [[
                    '_id' => 'oam-001',
                    'platform' => 'UAV',
                    'gsd' => 0.12,
                    'license' => 'CC-BY 4.0',
                    'provider' => 'OAM',
                    'bbox' => [-57.69, -16.08, -57.67, -16.06],
                ]],
            ], 200),
        ]);

        $service = new ImageryService(
            new OpenAerialMapProvider,
            new Cbers4aProvider,
            new Sentinel2Provider,
            new MunicipalOrthophotoProvider,
        );

        $acquisitions = $service->acquire('openaerialmap', [-57.7, -16.1, -57.6, -16.0]);

        $this->assertCount(1, $acquisitions);
        $this->assertSame('oam-001', $acquisitions[0]->external_id);
        $this->assertSame(1, ImageryAcquisition::query()->count());
    }

    public function test_footprint_extraction_and_classification_jobs(): void
    {
        $extractor = new FootprintExtractionService;
        $stats = $extractor->ingestDetections(null, [
            [
                'geometry' => [
                    'type' => 'Polygon',
                    'coordinates' => [[[-57.68, -16.07], [-57.6799, -16.07], [-57.6799, -16.0699], [-57.68, -16.0699], [-57.68, -16.07]]],
                ],
                'confidence' => 0.45,
                'area_m2' => 110.0,
                'roof_shape' => 'gabled',
                'roof_material' => 'ceramic',
            ],
        ]);

        $this->assertSame(1, $stats['total']);
        $this->assertSame(1, $stats['missing_from_osm']);
        $this->assertSame(1, $stats['needs_review']);
        $this->assertDatabaseHas((new BuildingDetection)->getTable(), ['validation_status' => 'necessita_revisao']);

        $building = Building::create([
            'internal_code' => 'IPTU-CLS-1',
            'footprint_area_m2' => 420.0,
            'estimated_height_m' => 12.0,
            'floors_count' => 4,
            'data_origin' => 'overture',
        ]);

        (new ClassifyBuilding($building->id))->handle();
        $building->refresh();

        $this->assertSame('comercial', $building->typology);
        $this->assertSame('comercial_escritorio', $building->architectural_family);
    }
}
