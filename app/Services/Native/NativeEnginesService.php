<?php

namespace App\Services\Native;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

/**
 * Orquestra os motores nativos compilados:
 * - Rust (ccdae-mesh-engine): tarefas de alta memória/CPU (malhas 3D GLB e inspeção binária)
 * - Go (ccdae-ops): tarefas leves de concorrência/I/O com baixo consumo de RAM (probes HTTP paralelos)
 */
class NativeEnginesService
{
    public function rustBinaryPath(): string
    {
        return base_path('native/bin/ccdae-mesh-engine');
    }

    public function goBinaryPath(): string
    {
        return base_path('native/bin/ccdae-ops');
    }

    public function isRustAvailable(): bool
    {
        return is_executable($this->rustBinaryPath());
    }

    public function isGoAvailable(): bool
    {
        return is_executable($this->goBinaryPath());
    }

    /**
     * Constrói um arquivo GLB usando o motor Rust (zero-GC) a partir do stream binário CMES.
     *
     * @param  array<int, array{positions: array<int, float>, indices: array<int, int>, color: array<int, float>}>  $meshes
     * @return array{binary: string, polygon_count: int, duration_ms?: float}|null
     */
    public function buildGlbViaRust(array $meshes): ?array
    {
        if (! $this->isRustAvailable()) {
            return null;
        }

        $stream = pack('VV', 0x434D4553, count($meshes));
        foreach ($meshes as $mesh) {
            $color = $mesh['color'] ?? [0.8, 0.8, 0.8, 1.0];
            $positions = $mesh['positions'] ?? [];
            $indices = $mesh['indices'] ?? [];

            $stream .= pack('ffffVV', (float) $color[0], (float) $color[1], (float) $color[2], (float) ($color[3] ?? 1.0), count($positions), count($indices));
            if ($positions !== []) {
                $stream .= pack('f*', ...$positions);
            }
            if ($indices !== []) {
                $stream .= pack('V*', ...$indices);
            }
        }

        $tmpOut = tempnam(sys_get_temp_dir(), 'ccdae_rust_').'.glb';
        $res = Process::timeout(30)->input($stream)->run([$this->rustBinaryPath(), 'build-glb', $tmpOut]);

        if (! $res->successful() || ! is_file($tmpOut)) {
            @unlink($tmpOut);

            return null;
        }

        $binary = file_get_contents($tmpOut);
        @unlink($tmpOut);
        if ($binary === false) {
            return null;
        }

        $meta = json_decode(trim($res->output()), true) ?? [];

        return [
            'binary' => $binary,
            'polygon_count' => (int) ($meta['polygon_count'] ?? 0),
            'duration_ms' => (float) ($meta['duration_ms'] ?? 0.0),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function inspectGlbViaRust(string $glbPath): ?array
    {
        if (! $this->isRustAvailable() || ! is_file($glbPath)) {
            return null;
        }

        $res = Process::timeout(10)->run([$this->rustBinaryPath(), 'inspect-glb', $glbPath]);
        if (! $res->successful()) {
            return null;
        }

        $decoded = json_decode(trim($res->output()), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Executa probes HTTP concorrentes em Go (goroutines) com mínimo uso de RAM.
     *
     * @param  array<int, array{name: string, url: string}>  $targets
     * @return array<string, mixed>|null
     */
    public function probeWithGo(array $targets): ?array
    {
        if ($targets === []) {
            return null;
        }

        if (! app()->runningUnitTests()) {
            try {
                $http = Http::timeout(3.5)->acceptJson()->post('http://laravel-go:8091/api/probe', $targets);
                if ($http->successful()) {
                    return $http->json();
                }
            } catch (\Throwable) {
            }
        }

        if (! $this->isGoAvailable()) {
            return null;
        }

        $res = Process::timeout(10)->run([
            $this->goBinaryPath(),
            'health-probe',
            json_encode($targets, JSON_THROW_ON_ERROR),
        ]);

        if (! $res->successful()) {
            return null;
        }

        $decoded = json_decode(trim($res->output()), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Retorna status consolidado dos motores Rust e Go para exibição nas telas Filament.
     *
     * @return array<string, mixed>
     */
    public function diagnostics(): array
    {
        $rustService = null;
        $goService = null;

        if (! app()->runningUnitTests()) {
            try {
                $r = Http::timeout(1.5)->acceptJson()->get('http://laravel-rust:8092/api/health');
                if ($r->successful()) {
                    $rustService = $r->json();
                }
            } catch (\Throwable) {
            }

            try {
                $g = Http::timeout(1.5)->acceptJson()->get('http://laravel-go:8091/api/health');
                if ($g->successful()) {
                    $goService = $g->json();
                }
            } catch (\Throwable) {
            }
        }

        $rust = ['available' => false, 'version' => null];
        if (is_array($rustService) && ($rustService['ok'] ?? false)) {
            $rust = [
                'available' => true,
                'name' => 'laravel-rust',
                'version' => $rustService['laravel'] ?? '0.2.0',
                'allocator' => $rustService['allocator'] ?? 'mimalloc',
                'role' => 'Alta RAM / CPU (Laravel Rust + GLB 3D)',
            ];
        } elseif ($this->isRustAvailable()) {
            $res = Process::timeout(5)->run([$this->rustBinaryPath(), 'version']);
            $meta = $res->successful() ? (json_decode(trim($res->output()), true) ?? []) : [];
            $rust = [
                'available' => $res->successful(),
                'name' => $meta['name'] ?? 'ccdae-mesh-engine',
                'version' => $meta['version'] ?? '0.1.0',
                'role' => 'Alta RAM / CPU (Malhas 3D GLB)',
            ];
        }

        $go = ['available' => false, 'go_version' => null, 'alloc_kb' => null];
        if (is_array($goService) && ($goService['ok'] ?? false)) {
            $go = [
                'available' => true,
                'name' => 'laravel-go',
                'version' => $goService['laravel'] ?? '0.1.0',
                'go_version' => $goService['go_version'] ?? null,
                'alloc_kb' => $goService['alloc_kb'] ?? null,
                'role' => 'Baixa RAM / Concorrência (Laravel Go)',
            ];
        } elseif ($this->isGoAvailable()) {
            $res = Process::timeout(5)->run([$this->goBinaryPath(), 'stats']);
            $meta = $res->successful() ? (json_decode(trim($res->output()), true) ?? []) : [];
            $go = [
                'available' => $res->successful(),
                'name' => $meta['name'] ?? 'ccdae-ops',
                'go_version' => $meta['go_version'] ?? null,
                'alloc_kb' => $meta['alloc_kb'] ?? null,
                'role' => 'Baixa RAM / Concorrência (Probes & Telemetria)',
            ];
        }

        $probes = is_array($goService['probes'] ?? null)
            ? $goService['probes']
            : ($this->probeWithGo([
                ['name' => 'Martin MVT', 'url' => (string) config('maps.martin.internal_catalog_url', 'http://martin:3000/catalog')],
                ['name' => 'TiTiler COG', 'url' => 'http://titiler:8080/healthz'],
            ])['results'] ?? []);

        return [
            'rust' => $rust,
            'go' => $go,
            'probes' => $probes,
        ];
    }
}
