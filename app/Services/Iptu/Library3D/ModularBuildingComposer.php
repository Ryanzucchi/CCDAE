<?php

namespace App\Services\Iptu\Library3D;

use Illuminate\Support\Facades\File;

/**
 * Compõe edificações modulares a partir dos componentes normalizados (paredes, telhados, portas, janelas e detalhes)
 * e exporta o resultado unificado em GLB para assets/buildings/generated/.
 */
class ModularBuildingComposer
{
    public function __construct(
        private readonly BuildingGlbNormalizer $normalizer,
        private readonly BuildingLibraryCatalog $catalog,
    ) {}

    /**
     * Compõe um edifício modular combinando peças de catálogo e salva em generated/{id}.glb.
     *
     * @param  array{
     *   id: string,
     *   name: string,
     *   typology?: string,
     *   floors?: int,
     *   width_m?: float,
     *   depth_m?: float,
     *   floor_height_m?: float,
     *   roof_type?: 'pitched'|'flat',
     *   wall_color?: array{0: float, 1: float, 2: float, 3: float},
     *   roof_color?: array{0: float, 1: float, 2: float, 3: float},
     *   components?: array<int, string>
     * }  $recipe
     * @return array<string, mixed>
     */
    public function compose(array $recipe): array
    {
        $id = $recipe['id'];
        $floors = max(1, (int) ($recipe['floors'] ?? 1));
        $width = max(3.0, (float) ($recipe['width_m'] ?? 8.0));
        $depth = max(3.0, (float) ($recipe['depth_m'] ?? 6.5));
        $floorHeight = max(2.5, (float) ($recipe['floor_height_m'] ?? 3.0));
        $roofType = ($recipe['roof_type'] ?? 'pitched') === 'flat' ? 'flat' : 'pitched';
        $wallColor = $recipe['wall_color'] ?? [0.89, 0.86, 0.79, 1.0];
        $roofColor = $recipe['roof_color'] ?? [0.66, 0.30, 0.21, 1.0];

        $parts = [];
        // Base / calçada
        $parts[] = [
            'size' => [$width + 0.6, 0.18, $depth + 0.6],
            'offset' => [0.0, 0.0, 0.0],
            'color' => [0.55, 0.58, 0.62, 1.0],
        ];

        // Pavimentos modulares
        for ($f = 0; $f < $floors; $f++) {
            $baseY = 0.18 + ($f * $floorHeight);
            $parts[] = [
                'size' => [$width, $floorHeight, $depth],
                'offset' => [0.0, $baseY, 0.0],
                'color' => $wallColor,
            ];

            // Janelas frontais por pavimento
            $winCount = max(2, (int) floor($width / 2.8));
            $spacing = $width / ($winCount + 1);
            for ($wIdx = 1; $wIdx <= $winCount; $wIdx++) {
                $wx = -($width / 2.0) + ($spacing * $wIdx);
                // No térreo, deixa o centro para a porta
                if ($f === 0 && abs($wx) < 0.9) {
                    continue;
                }
                $parts[] = [
                    'size' => [1.1, 1.15, 0.12],
                    'offset' => [$wx, $baseY + 1.0, ($depth / 2.0) + 0.04],
                    'color' => [0.22, 0.48, 0.68, 0.92],
                ];
            }
        }

        // Porta principal no térreo
        $parts[] = [
            'size' => [1.15, 2.15, 0.14],
            'offset' => [0.0, 0.18, ($depth / 2.0) + 0.05],
            'color' => [0.36, 0.22, 0.14, 1.0],
        ];

        // Telhado modular
        $topY = 0.18 + ($floors * $floorHeight);
        if ($roofType === 'pitched') {
            $parts[] = [
                'shape' => 'gable',
                'size' => [$width + 0.5, 1.65, $depth + 0.5],
                'offset' => [0.0, $topY, 0.0],
                'color' => $roofColor,
            ];
        } else {
            $parts[] = [
                'size' => [$width + 0.3, 0.35, $depth + 0.3],
                'offset' => [0.0, $topY, 0.0],
                'color' => $roofColor,
            ];
        }

        // Elementos típicos brasileiros (varanda frontal, muro de divisa e portão)
        if (! empty($recipe['has_porch'])) {
            $parts[] = [
                'size' => [$width * 0.65, 0.16, 1.8],
                'offset' => [0.0, 0.18 + $floorHeight, ($depth / 2.0) + 0.9],
                'color' => $roofColor,
            ];
        }

        if (! empty($recipe['has_wall_fence'])) {
            $fenceZ = ($depth / 2.0) + 2.4;
            $leftW = max(1.5, ($width * 0.45));
            // Muro esquerdo
            $parts[] = [
                'size' => [$leftW, 1.85, 0.2],
                'offset' => [-($width / 2.0) + ($leftW / 2.0), 0.0, $fenceZ],
                'color' => [0.84, 0.82, 0.78, 1.0],
            ];
            // Muro direito
            $parts[] = [
                'size' => [$leftW, 1.85, 0.2],
                'offset' => [($width / 2.0) - ($leftW / 2.0), 0.0, $fenceZ],
                'color' => [0.84, 0.82, 0.78, 1.0],
            ];
            // Portão metálico central
            $gateW = max(1.4, $width - ($leftW * 2.0));
            $parts[] = [
                'size' => [$gateW, 1.8, 0.1],
                'offset' => [0.0, 0.0, $fenceZ],
                'color' => [0.24, 0.28, 0.34, 1.0],
            ];
        }

        $glb = $this->normalizer->buildNormalizedGlb($parts);
        $relative = "generated/{$id}.glb";
        $absPath = $this->catalog->basePath($relative);
        File::ensureDirectoryExists(dirname($absPath));
        File::put($absPath, $glb['binary']);

        $meta = $this->normalizer->inspect($absPath);

        return [
            'id' => $id,
            'name' => $recipe['name'],
            'collection' => 'kenney',
            'category' => 'generated',
            'typology' => $recipe['typology'] ?? 'residencial',
            'file' => $relative,
            'composed_from' => $recipe['components'] ?? [],
            'floors' => $floors,
            'roof_type' => $roofType,
            'polygon_count' => $glb['polygon_count'],
            'dimensions_m' => $meta['dimensions_m'],
            'pivot' => $meta['pivot'],
            'scale_to_meters' => $meta['scale_to_meters'],
            'file_size_bytes' => $meta['file_size_bytes'],
            'checksum_sha256' => $meta['checksum_sha256'],
            'lod' => ['lod1', 'lod2', 'lod3'],
            'instancing_ready' => true,
        ];
    }
}
