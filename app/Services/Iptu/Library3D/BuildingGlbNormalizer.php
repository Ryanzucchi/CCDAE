<?php

namespace App\Services\Iptu\Library3D;

use App\Services\Iptu\Procedural\GltfBinaryWriter;
use App\Services\Native\NativeEnginesService;
use RuntimeException;

/**
 * Inspeciona, valida e normaliza modelos GLB (escala em metros, +Y up, pivô base-centro).
 */
class BuildingGlbNormalizer
{
    public function __construct(
        private readonly GltfBinaryWriter $writer,
    ) {}

    /**
     * Lê o cabeçalho e o chunk JSON de um arquivo GLB e extrai métricas normalizadas.
     *
     * @return array{
     *   valid: bool,
     *   gltf_version: string,
     *   dimensions_m: array{width: float, height: float, depth: float},
     *   pivot: string,
     *   scale_to_meters: float,
     *   mesh_count: int,
     *   material_count: int,
     *   checksum_sha256: string,
     *   file_size_bytes: int
     * }
     */
    public function inspect(string $glbPath): array
    {
        if (app()->bound(NativeEnginesService::class)) {
            $rustCheck = app(NativeEnginesService::class)->inspectGlbViaRust($glbPath);
            if ($rustCheck !== null && empty($rustCheck['valid'])) {
                throw new RuntimeException("GLB inválido segundo ccdae-core (Rust): {$glbPath}");
            }
        }

        $binary = file_get_contents($glbPath);
        if ($binary === false || strlen($binary) < 20) {
            throw new RuntimeException("Arquivo GLB inválido ou vazio: {$glbPath}");
        }

        $header = unpack('Vmagic/Vversion/Vlength', substr($binary, 0, 12));
        if (($header['magic'] ?? 0) !== 0x46546C67 || ($header['version'] ?? 0) !== 2) {
            throw new RuntimeException("Formato GLB 2.0 inválido: {$glbPath}");
        }

        $chunkHeader = unpack('VchunkLength/VchunkType', substr($binary, 12, 8));
        if (($chunkHeader['chunkType'] ?? 0) !== 0x4E4F534A) {
            throw new RuntimeException("Chunk JSON ausente no GLB: {$glbPath}");
        }

        $jsonRaw = substr($binary, 20, (int) $chunkHeader['chunkLength']);
        $gltf = json_decode($jsonRaw, true);
        if (! is_array($gltf)) {
            throw new RuntimeException("JSON glTF inválido em: {$glbPath}");
        }

        $min = [INF, INF, INF];
        $max = [-INF, -INF, -INF];
        $hasBounds = false;

        foreach (($gltf['meshes'] ?? []) as $mesh) {
            foreach (($mesh['primitives'] ?? []) as $primitive) {
                $posAccessorIdx = $primitive['attributes']['POSITION'] ?? null;
                if ($posAccessorIdx === null) {
                    continue;
                }
                $acc = $gltf['accessors'][$posAccessorIdx] ?? null;
                if (isset($acc['min'], $acc['max']) && count($acc['min']) === 3 && count($acc['max']) === 3) {
                    $hasBounds = true;
                    for ($i = 0; $i < 3; $i++) {
                        $min[$i] = min($min[$i], (float) $acc['min'][$i]);
                        $max[$i] = max($max[$i], (float) $acc['max'][$i]);
                    }
                }
            }
        }

        $width = $hasBounds ? round(max(0.05, $max[0] - $min[0]), 3) : 1.0;
        $height = $hasBounds ? round(max(0.05, $max[1] - $min[1]), 3) : 1.0;
        $depth = $hasBounds ? round(max(0.05, $max[2] - $min[2]), 3) : 1.0;

        // Se o modelo importado estiver em centímetros (ex.: > 120m de altura), calcula fator de normalização
        $scaleToMeters = $height > 120.0 ? 0.01 : 1.0;

        return [
            'valid' => true,
            'gltf_version' => (string) ($gltf['asset']['version'] ?? '2.0'),
            'dimensions_m' => [
                'width' => round($width * $scaleToMeters, 3),
                'height' => round($height * $scaleToMeters, 3),
                'depth' => round($depth * $scaleToMeters, 3),
            ],
            'pivot' => 'bottom-center',
            'scale_to_meters' => $scaleToMeters,
            'mesh_count' => count($gltf['meshes'] ?? []),
            'material_count' => count($gltf['materials'] ?? []),
            'checksum_sha256' => hash('sha256', $binary),
            'file_size_bytes' => strlen($binary),
        ];
    }

    /**
     * Gera um arquivo GLB normalizado (pivô na base central y=0, +Y up, escala 1u=1m) a partir de caixas/prismas.
     *
     * @param  array<int, array{
     *   shape?: 'box'|'gable',
     *   offset?: array{0: float, 1: float, 2: float},
     *   size: array{0: float, 1: float, 2: float},
     *   color: array{0: float, 1: float, 2: float, 3: float}
     * }>  $parts
     * @return array{binary: string, polygon_count: int}
     */
    public function buildNormalizedGlb(array $parts): array
    {
        $meshes = [];
        foreach ($parts as $part) {
            $size = $part['size'];
            $offset = $part['offset'] ?? [0.0, 0.0, 0.0];
            $shape = $part['shape'] ?? 'box';

            $meshes[] = $shape === 'gable'
                ? $this->createGableMesh((float) $size[0], (float) $size[1], (float) $size[2], $offset, $part['color'])
                : $this->createBoxMesh((float) $size[0], (float) $size[1], (float) $size[2], $offset, $part['color']);
        }

        return $this->writer->buildGlb($meshes);
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $offset
     * @param  array{0: float, 1: float, 2: float, 3: float}  $color
     * @return array{positions: array<int, float>, indices: array<int, int>, color: array<int, float>}
     */
    private function createBoxMesh(float $w, float $h, float $d, array $offset, array $color): array
    {
        $hx = $w / 2.0;
        $hz = $d / 2.0;
        [$ox, $oy, $oz] = $offset;

        $positions = [
            -$hx + $ox, $oy,      -$hz + $oz,
             $hx + $ox, $oy,      -$hz + $oz,
             $hx + $ox, $oy + $h, -$hz + $oz,
            -$hx + $ox, $oy + $h, -$hz + $oz,
            -$hx + $ox, $oy,       $hz + $oz,
             $hx + $ox, $oy,       $hz + $oz,
             $hx + $ox, $oy + $h,  $hz + $oz,
            -$hx + $ox, $oy + $h,  $hz + $oz,
        ];

        $indices = [
            0, 2, 1, 0, 3, 2, // back
            4, 5, 6, 4, 6, 7, // front
            0, 4, 7, 0, 7, 3, // left
            1, 2, 6, 1, 6, 5, // right
            3, 7, 6, 3, 6, 2, // top
            0, 1, 5, 0, 5, 4, // bottom
        ];

        return ['positions' => $positions, 'indices' => $indices, 'color' => $color];
    }

    /**
     * @param  array{0: float, 1: float, 2: float}  $offset
     * @param  array{0: float, 1: float, 2: float, 3: float}  $color
     * @return array{positions: array<int, float>, indices: array<int, int>, color: array<int, float>}
     */
    private function createGableMesh(float $w, float $h, float $d, array $offset, array $color): array
    {
        $hx = $w / 2.0;
        $hz = $d / 2.0;
        [$ox, $oy, $oz] = $offset;

        // Prisma triangular (telhado duas águas) com base em y=$oy e cumeeira em y=$oy+$h ao longo de X
        $positions = [
            -$hx + $ox, $oy,      -$hz + $oz, // 0 back-left
             $hx + $ox, $oy,      -$hz + $oz, // 1 back-right
             $hx + $ox, $oy,       $hz + $oz, // 2 front-right
            -$hx + $ox, $oy,       $hz + $oz, // 3 front-left
            -$hx + $ox, $oy + $h,  $oz,       // 4 ridge-left
             $hx + $ox, $oy + $h,  $oz,       // 5 ridge-right
        ];

        $indices = [
            0, 1, 5, 0, 5, 4, // back slope
            3, 4, 5, 3, 5, 2, // front slope
            0, 4, 3,          // left gable
            1, 2, 5,          // right gable
            0, 3, 2, 0, 2, 1, // bottom
        ];

        return ['positions' => $positions, 'indices' => $indices, 'color' => $color];
    }
}
