<?php

namespace Tests\Feature\Iptu;

use App\Models\Iptu\Building;
use App\Models\Iptu\BuildingModelVersion;
use App\Models\User;
use App\Services\Iptu\Procedural\ProceduralBuildingGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DigitalTwin3DAndManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_procedural_generator_creates_glb_lods_and_versions(): void
    {
        Storage::fake('local');

        $building = Building::create([
            'internal_code' => 'IPTU-3D-001',
            'neighborhood' => 'Centro',
            'footprint_area_m2' => 140.0,
            'perimeter_m' => 48.0,
            'estimated_height_m' => 6.4,
            'floors_count' => 2,
            'typology' => 'residencial',
            'architectural_family' => 'residencial_sobrado',
            'data_origin' => 'overture',
        ]);

        /** @var ProceduralBuildingGenerator $generator */
        $generator = app(ProceduralBuildingGenerator::class);
        $model = $generator->generate($building);

        $building->refresh();
        $this->assertTrue($building->has_3d_model);
        $this->assertSame(1, $model->current_version);
        $this->assertNotNull($model->lod1_path);
        $this->assertNotNull($model->lod2_path);
        $this->assertNotNull($model->lod3_path);

        Storage::disk('local')->assertExists($model->lod1_path);
        Storage::disk('local')->assertExists($model->lod2_path);
        Storage::disk('local')->assertExists($model->lod3_path);

        $glbBytes = Storage::disk('local')->get($model->lod2_path);
        $this->assertSame('glTF', substr($glbBytes, 0, 4));
        $this->assertSame(3, BuildingModelVersion::query()->where('building_model_id', $model->id)->count());

        $user = User::factory()->create();
        $this->actingAs($user)
            ->get("/api/iptu/models/{$model->id}/lod/lod2")
            ->assertOk()
            ->assertHeader('Content-Type', 'model/gltf-binary');
    }

    public function test_api_manual_correction_updates_provenance_and_audit_trail(): void
    {
        $user = User::factory()->create();
        $building = Building::create([
            'internal_code' => 'IPTU-EDIT-001',
            'estimated_height_m' => 6.0,
            'floors_count' => 2,
            'data_origin' => 'estimated',
            'validation_status' => 'pendente',
        ]);

        $this->actingAs($user)
            ->patchJson("/api/iptu/buildings/{$building->id}", [
                'estimated_height_m' => 9.5,
                'floors_count' => 3,
                'typology' => 'comercial',
                'validation_status' => 'validada',
                'notes' => 'Conferido em ortofoto',
            ])
            ->assertOk()
            ->assertJsonPath('building.data_origin', 'manual')
            ->assertJsonPath('building.validation_status', 'validada');

        $this->assertDatabaseHas($building->validations()->getRelated()->getTable(), [
            'building_id' => $building->id,
            'new_status' => 'validada',
            'validation_type' => 'manual',
        ]);
    }

    public function test_calibrate_offset_logs_audit_and_returns_distance(): void
    {
        $user = User::factory()->create();
        Building::create([
            'internal_code' => 'IPTU-CAL-001',
            'data_origin' => 'overture',
        ]);

        $this->actingAs($user)
            ->postJson('/api/iptu/buildings/calibrate-offset', [
                'delta_lng' => -0.00005,
                'delta_lat' => -0.00004,
                'scope' => 'all',
                'provider' => 'overture',
            ])
            ->assertOk()
            ->assertJsonPath('affected', 1);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'iptu_calibration',
        ]);
    }

    public function test_iptu_filament_pages_and_resources_render(): void
    {
        $user = User::factory()->create();

        foreach (['/admin', '/iptu', '/iptu/mapa-edificacoes', '/iptu/mapa-quadras', '/iptu/edificacoes', '/iptu/imoveis', '/iptu/quadras', '/iptu/imagens', '/iptu/deteccoes', '/iptu/operacoes-iptu'] as $uri) {
            $this->actingAs($user)->get($uri)->assertOk();
        }
    }
}
