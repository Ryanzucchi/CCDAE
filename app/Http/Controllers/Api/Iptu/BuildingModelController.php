<?php

namespace App\Http\Controllers\Api\Iptu;

use App\Http\Controllers\Controller;
use App\Models\Iptu\BuildingModel;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BuildingModelController extends Controller
{
    public function download(int $buildingModel, string $lod): StreamedResponse
    {
        abort_unless(in_array($lod, ['lod1', 'lod2', 'lod3'], true), 404);

        $model = BuildingModel::query()->findOrFail($buildingModel);
        $column = "{$lod}_path";
        $path = $model->{$column} ?: $model->lod2_path ?: $model->lod1_path;
        $disk = (string) config('data_sources.iptu.models.disk', 'local');

        abort_unless($path && Storage::disk($disk)->exists($path), 404);

        return Storage::disk($disk)->response($path, "{$model->model_code}_{$lod}.glb", [
            'Content-Type' => 'model/gltf-binary',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
