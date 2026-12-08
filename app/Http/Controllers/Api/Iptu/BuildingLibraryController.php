<?php

namespace App\Http\Controllers\Api\Iptu;

use App\Http\Controllers\Controller;
use App\Services\Iptu\Library3D\BuildingLibraryCatalog;
use App\Services\Maps\MapCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BuildingLibraryController extends Controller
{
    public function catalog(Request $request, BuildingLibraryCatalog $catalog, MapCacheService $cache): JsonResponse
    {
        $collection = $request->query('collection');
        $category = $request->query('category');
        $typology = $request->query('typology');
        $kind = $request->query('kind');

        $key = 'library3d:catalog:'.md5(json_encode([$collection, $category, $typology, $kind]));
        $payload = $cache->remember($key, 600, function () use ($catalog, $collection, $category, $typology, $kind): array {
            $data = $catalog->read();
            $models = $catalog->listModels(
                is_string($collection) ? $collection : null,
                is_string($category) ? $category : null,
                is_string($typology) ? $typology : null,
                is_string($kind) ? $kind : null,
            );

            return [
                'schema_version' => $data['schema_version'] ?? '1.0',
                'normalization' => $data['normalization'] ?? [],
                'collections' => $data['collections'] ?? [],
                'count' => count($models),
                'models' => $models,
            ];
        });

        return response()->json($payload);
    }

    public function download(string $modelId, BuildingLibraryCatalog $catalog): BinaryFileResponse
    {
        abort_unless((bool) preg_match('/^[a-zA-Z0-9_\-]+$/', $modelId), 404);

        $path = $catalog->resolveAbsoluteGlbPath($modelId);
        abort_unless($path !== null, 404);

        return response()->file($path, [
            'Content-Type' => 'model/gltf-binary',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
