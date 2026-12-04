<?php

namespace App\Services\Iptu\Imagery;

use App\Services\Iptu\Imagery\Contracts\ImageryProviderInterface;
use Illuminate\Support\Facades\Http;

class Sentinel2Provider implements ImageryProviderInterface
{
    public function code(): string
    {
        return 'sentinel2';
    }

    public function name(): string
    {
        return 'Copernicus Sentinel-2 L2A';
    }

    public function defaultLicense(): string
    {
        return 'Copernicus Open Access';
    }

    public function defaultAttribution(): string
    {
        return 'ESA Copernicus Sentinel-2';
    }

    public function search(array $bbox, array $options = []): array
    {
        $url = (string) config('data_sources.iptu.imagery.sentinel_stac_url', 'https://earth-search.aws.element84.com/v1/search');
        $response = Http::timeout(25)->post($url, [
            'collections' => ['sentinel-2-l2a'],
            'bbox' => $bbox,
            'limit' => (int) ($options['limit'] ?? 10),
        ]);

        if (! $response->successful()) {
            return [];
        }

        $results = [];
        foreach ($response->json('features', []) as $feature) {
            $props = $feature['properties'] ?? [];
            $assets = $feature['assets'] ?? [];
            $results[] = [
                'external_id' => (string) ($feature['id'] ?? ''),
                'sensor' => 'Sentinel-2 MSI',
                'captured_at' => $props['datetime'] ?? null,
                'spatial_resolution_m' => 10.0,
                'processing_level' => 'L2A',
                'cloud_cover_pct' => isset($props['eo:cloud_cover']) ? (float) $props['eo:cloud_cover'] : null,
                'license' => $this->defaultLicense(),
                'attribution' => $this->defaultAttribution(),
                'bbox' => $feature['bbox'] ?? $bbox,
                'download_url' => $assets['visual']['href'] ?? null,
                'metadata' => $props,
            ];
        }

        return $results;
    }
}
