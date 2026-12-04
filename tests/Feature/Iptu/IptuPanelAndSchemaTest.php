<?php

namespace Tests\Feature\Iptu;

use App\Models\Iptu\Building;
use App\Models\Iptu\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IptuPanelAndSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_iptu_login_page_renders(): void
    {
        $this->get('/iptu/login')->assertOk();
    }

    public function test_iptu_dashboard_requires_authentication_and_renders_for_user(): void
    {
        $this->get('/iptu')->assertRedirect('/iptu/login');

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/iptu')
            ->assertOk();
    }

    public function test_iptu_models_persist_with_provenance_and_activity_log(): void
    {
        $property = Property::create([
            'cadastral_code' => 'CAD-001',
            'neighborhood' => 'Centro',
            'address' => 'Rua Exemplo, 100',
            'parcel_area_m2' => 450.00,
            'data_origin' => 'manual',
            'confidence' => 1.0,
        ]);

        $building = Building::create([
            'internal_code' => 'BLD-001',
            'property_id' => $property->id,
            'neighborhood' => 'Centro',
            'footprint_area_m2' => 180.50,
            'perimeter_m' => 56.00,
            'estimated_height_m' => 6.50,
            'floors_count' => 2,
            'typology' => 'residencial',
            'architectural_family' => 'sobrado',
            'data_origin' => 'estimated',
            'confidence' => 0.85,
            'validation_status' => 'pendente',
            'processing_status' => 'pendente',
        ]);

        $this->assertDatabaseHas($building->getTable(), [
            'internal_code' => 'BLD-001',
            'property_id' => $property->id,
            'data_origin' => 'estimated',
        ]);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'iptu_building',
            'subject_id' => $building->id,
        ]);
    }
}
