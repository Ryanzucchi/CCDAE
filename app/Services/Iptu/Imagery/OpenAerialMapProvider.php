<?php

namespace App\Services\Iptu\Imagery;

use App\Services\Iptu\Imagery\Contracts\ImageryProviderInterface;
use Illuminate\Support\Facades\Http;

class OpenAerialMapProvider implements ImageryProviderInterface
{
    public function code(): string
    {
        return 'openaerialmap';
    }

    public function name(): string
    {
        return 'OpenAerialMap';
    }

    public function defaultLicense(): string
    {
        return 'CC-BY 4.0';
    }

    public function defaultAttribution(): string
    {
        return 'OpenAerialMap Contributors';
    }

    public function search(array $bbox, array $options = []): array
    {
        $url = (string) config('data_sources.iptu.imagery.openaerialmap_url', 'https://api.openaerialmap.org/meta');
        $response = Http::timeout(20)->get($url, [
            'bbox' => implode(',', $bbox),
            'limit' => (int) ($options['limit'] ?? 10),
        ]);

        if (! $response->successful()) {
            return [];
        }

        $results = [];
        foreach ($response->json('results', []) as $item) {
            $results[] = [
                'external_id' => (string) ($item['_id'] ?? $item['uuid'] ?? ''),
                'sensor' => $item['platform'] ?? $item['sensor'] ?? 'UAV/Aerial',
                'captured_at' => $item['acquisition_start'] ?? $item['uploaded_at'] ?? null,
                'spatial_resolution_m' => isset($item['gsd']) ? (float) $item['gsd'] : null,
                'processing_level' => 'ortho',
                'cloud_cover_pct' => null,
                'license' => $item['license'] ?? $this->defaultLicense(),
                'attribution' => $item['provider'] ?? $this->defaultAttribution(),
                'bbox' => $item['bbox'] ?? $bbox,
                'download_url' => $item['uuid'] ?? null,
                'metadata' => $item,
            ];
        }

        return $results;
    }
}
