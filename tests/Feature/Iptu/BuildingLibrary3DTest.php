<?php

namespace Tests\Feature\Iptu;

use App\Models\Iptu\Building;
use App\Models\User;
use App\Services\Iptu\Library3D\BuildingGlbNormalizer;
use App\Services\Iptu\Library3D\BuildingLibraryCatalog;
use App\Services\Iptu\Library3D\BuildingLibraryMapperService;
use App\Services\Iptu\Library3D\ModularBuildingComposer;
use App\Services\Maps\MapCacheService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class BuildingLibrary3DTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalog_contains_collections_licenses_components_and_presets(): void
    {
        $catalog = app(BuildingLibraryCatalog::class);
        $data = $catalog->read();

        $this->assertSame('1.0', $data['schema_version']);
        $this->assertArrayHasKey('kenney', $data['collections']);
        $this->assertArrayHasKey('predios-brasil', $data['collections']);
        $this->assertArrayHasKey('kit-cidade', $data['collections']);

        foreach (['KENNEY_CC0.txt', 'PREDIOS_BRASIL_LICENSE.txt', 'KIT_CIDADE_LICENSE.txt', 'THIRD_PARTY_NOTICES.md'] as $license) {
            $this->assertFileExists($catalog->basePath("licenses/{$license}"));
        }

        $categories = collect($data['components'])->pluck('category')->unique()->all();
        foreach (['walls', 'roofs', 'windows', 'doors', 'details'] as $cat) {
            $this->assertContains($cat, $categories);
        }

        $typologies = collect($data['presets'])->pluck('typology')->unique()->all();
        $this->assertContains('residencial', $typologies);
        $this->assertContains('comercial', $typologies);
    }

    public function test_glb_normalizer_and_modular_composer_produce_valid_normalized_glb(): void
    {
        $normalizer = app(BuildingGlbNormalizer::class);
        $composer = app(ModularBuildingComposer::class);
        $catalog = app(BuildingLibraryCatalog::class);

        $composed = $composer->compose([
            'id' => 'test_modular_unit',
            'name' => 'Unidade Teste Modular',
            'typology' => 'residencial',
            'floors' => 2,
            'width_m' => 8.0,
            'depth_m' => 6.0,
        ]);

        $abs = $catalog->basePath($composed['file']);
        $this->assertFileExists($abs);

        $meta = $normalizer->inspect($abs);
        $this->assertTrue($meta['valid']);
        $this->assertSame('2.0', $meta['gltf_version']);
        $this->assertSame('bottom-center', $meta['pivot']);
        $this->assertGreaterThan(5.0, $meta['dimensions_m']['height']);

        File::delete($abs);
    }

    public function test_library_api_returns_catalog_and_streams_glb(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/iptu/library/catalog?collection=predios-brasil')
            ->assertOk()
            ->assertJsonPath('models.0.collection', 'predios-brasil');

        $response = $this->actingAs($user)
            ->get('/api/iptu/library/models/pb_residencial_terrea');

        $response->assertOk();
        $this->assertSame('model/gltf-binary', $response->headers->get('Content-Type'));
    }

    public function test_mapper_persists_library_model_and_transforms_and_map_cache_works(): void
    {
        $building = Building::create([
            'internal_code' => 'IPTU-MAP-001',
            'typology' => 'residencial',
            'architectural_family' => 'residencial_terrea',
            'floors_count' => 1,
            'estimated_height_m' => 4.2,
            'footprint_area_m2' => 95.0,
            'data_origin' => 'manual',
        ]);

        $res = app(BuildingLibraryMapperService::class)->mapBuildings();
        $this->assertSame(1, $res['mapped']);

        $building->refresh();
        $this->assertSame('pb_residencial_terrea', $building->library_model_id);
        $this->assertGreaterThan(0.3, (float) $building->model_scale_x);
        $this->assertGreaterThan(0.3, (float) $building->model_scale_y);

        $cache = app(MapCacheService::class);
        $calls = 0;
        $v1 = $cache->remember('test:key', 60, function () use (&$calls) {
            $calls++;

            return ['ok' => true];
        });
        $v2 = $cache->remember('test:key', 60, function () use (&$calls) {
            $calls++;

            return ['ok' => false];
        });
        $this->assertSame(1, $calls);
        $this->assertSame($v1, $v2);
    }
}
