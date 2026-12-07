<?php

namespace Tests\Feature\Native;

use App\Models\User;
use App\Services\Health\SystemHealthService;
use App\Services\Iptu\Procedural\GltfBinaryWriter;
use App\Services\Native\NativeEnginesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NativeEnginesTest extends TestCase
{
    use RefreshDatabase;

    public function test_rust_engine_builds_and_inspects_valid_glb(): void
    {
        $native = app(NativeEnginesService::class);
        $this->assertTrue($native->isRustAvailable(), 'Binário Rust ccdae-mesh-engine deve estar compilado');

        $writer = app(GltfBinaryWriter::class);
        $glb = $writer->buildGlb([[
            'positions' => [
                0.0, 0.0, 0.0,
                2.0, 0.0, 0.0,
                2.0, 3.0, 0.0,
            ],
            'indices' => [0, 1, 2],
            'color' => [0.8, 0.4, 0.2, 1.0],
        ]]);

        $this->assertSame(1, $glb['polygon_count']);
        $this->assertStringStartsWith('glTF', $glb['binary']);

        $tmp = tempnam(sys_get_temp_dir(), 'test_rust_').'.glb';
        file_put_contents($tmp, $glb['binary']);

        $inspected = $native->inspectGlbViaRust($tmp);
        @unlink($tmp);

        $this->assertIsArray($inspected);
        $this->assertTrue($inspected['valid'] ?? false);
        $this->assertSame('rust', $inspected['engine'] ?? null);
        $this->assertSame('2.0', $inspected['gltf_version'] ?? null);
    }

    public function test_go_engine_runs_diagnostics_and_system_health_renders(): void
    {
        $native = app(NativeEnginesService::class);
        $this->assertTrue($native->isGoAvailable(), 'Binário Go ccdae-ops deve estar compilado');

        $diag = $native->diagnostics();
        $this->assertTrue($diag['rust']['available'] ?? false);
        $this->assertTrue($diag['go']['available'] ?? false);

        $report = app(SystemHealthService::class)->getHealthReport();
        $this->assertArrayHasKey('native_engines', $report);

        $user = User::factory()->create();
        $this->actingAs($user)->get('/admin/system-health')->assertOk();
        $this->actingAs($user)->get('/iptu/operacoes-iptu')->assertOk();
    }
}
