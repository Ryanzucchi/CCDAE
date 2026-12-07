<?php

namespace App\Services\Iptu\Procedural;

use App\Services\Native\NativeEnginesService;

/**
 * Escritor binário glTF 2.0 (.glb) determinístico para modelos Low Poly de edificações.
 */
class GltfBinaryWriter
{
    /**
     * Constrói um arquivo GLB contendo múltiplas submalhas (paredes, telhado, aberturas, anexos).
     *
     * @param  array<int, array{positions: array<int, float>, indices: array<int, int>, color: array<int, float>}>  $meshes
     * @return array{binary: string, polygon_count: int}
     */
    public function buildGlb(array $meshes): array
    {
        if (app()->bound(NativeEnginesService::class)) {
            $rust = app(NativeEnginesService::class)->buildGlbViaRust($meshes);
            if ($rust !== null) {
                return [
                    'binary' => $rust['binary'],
                    'polygon_count' => $rust['polygon_count'],
                ];
            }
        }

        $bin = '';
        $bufferViews = [];
        $accessors = [];
        $gltfMeshes = [];
        $gltfNodes = [];
        $materials = [];
        $totalTriangles = 0;

        foreach ($meshes as $idx => $mesh) {
            $positions = $mesh['positions'];
            $indices = $mesh['indices'];
            if (count($positions) < 9 || count($indices) < 3) {
                continue;
            }

            $totalTriangles += (int) floor(count($indices) / 3);
            $min = [INF, INF, INF];
            $max = [-INF, -INF, -INF];
            for ($i = 0; $i < count($positions); $i += 3) {
                for ($c = 0; $c < 3; $c++) {
                    $v = (float) $positions[$i + $c];
                    $min[$c] = min($min[$c], $v);
                    $max[$c] = max($max[$c], $v);
                }
            }

            $posBytes = pack('f*', ...$positions);
            $posOffset = strlen($bin);
            $bin .= $posBytes;
            while (strlen($bin) % 4 !== 0) {
                $bin .= "\x00";
            }

            $idxBytes = pack('V*', ...$indices);
            $idxOffset = strlen($bin);
            $bin .= $idxBytes;
            while (strlen($bin) % 4 !== 0) {
                $bin .= "\x00";
            }

            $posViewIdx = count($bufferViews);
            $bufferViews[] = ['buffer' => 0, 'byteOffset' => $posOffset, 'byteLength' => strlen($posBytes), 'target' => 34962];
            $idxViewIdx = count($bufferViews);
            $bufferViews[] = ['buffer' => 0, 'byteOffset' => $idxOffset, 'byteLength' => strlen($idxBytes), 'target' => 34963];

            $posAccIdx = count($accessors);
            $accessors[] = [
                'bufferView' => $posViewIdx,
                'componentType' => 5126, // FLOAT
                'count' => (int) (count($positions) / 3),
                'type' => 'VEC3',
                'min' => $min,
                'max' => $max,
            ];

            $idxAccIdx = count($accessors);
            $accessors[] = [
                'bufferView' => $idxViewIdx,
                'componentType' => 5125, // UNSIGNED_INT
                'count' => count($indices),
                'type' => 'SCALAR',
            ];

            $matIdx = count($materials);
            $materials[] = [
                'name' => 'mat_'.$idx,
                'pbrMetallicRoughness' => [
                    'baseColorFactor' => $mesh['color'],
                    'metallicFactor' => 0.05,
                    'roughnessFactor' => 0.85,
                ],
                'doubleSided' => true,
            ];

            $meshIdx = count($gltfMeshes);
            $gltfMeshes[] = [
                'primitives' => [[
                    'attributes' => ['POSITION' => $posAccIdx],
                    'indices' => $idxAccIdx,
                    'material' => $matIdx,
                ]],
            ];
            $gltfNodes[] = ['mesh' => $meshIdx];
        }

        $gltf = [
            'asset' => ['version' => '2.0', 'generator' => 'CCDAE ProceduralBuildingGenerator'],
            'scene' => 0,
            'scenes' => [['nodes' => array_keys($gltfNodes)]],
            'nodes' => $gltfNodes,
            'meshes' => $gltfMeshes,
            'materials' => $materials,
            'accessors' => $accessors,
            'bufferViews' => $bufferViews,
            'buffers' => [['byteLength' => strlen($bin)]],
        ];

        $json = json_encode($gltf, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        while (strlen($json) % 4 !== 0) {
            $json .= ' ';
        }

        $totalLength = 12 + 8 + strlen($json) + 8 + strlen($bin);
        $header = pack('a4VV', 'glTF', 2, $totalLength);
        $jsonChunk = pack('Va4', strlen($json), 'JSON').$json;
        $binChunk = pack('Va4', strlen($bin), "BIN\x00").$bin;

        return [
            'binary' => $header.$jsonChunk.$binChunk,
            'polygon_count' => $totalTriangles,
        ];
    }
}
