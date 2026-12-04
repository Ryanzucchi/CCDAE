<?php

namespace App\Services\Iptu\Imagery;

use App\Services\Iptu\Imagery\Contracts\ImageryProviderInterface;
use Illuminate\Support\Facades\Http;

class Cbers4aProvider implements ImageryProviderInterface
{
    public function code(): string
    {
        return 'cbers4a';
    }

    public function name(): string
    {
        return 'INPE / CBERS-4A (Brazil Data Cube STAC)';
    }

    public function defaultLicense(): string
    {
        return 'CC-BY-SA 4.0 (INPE)';
    }

    public function defaultAttribution(): string
    {
        return 'INPE / CBERS-4A';
    }

    public function search(array $bbox, array $options = []): array
    {
        $url = (string) config('data_sources.iptu.imagery.cbers_stac_url', 'https://data.inpe.br/bdc/stac/v1/search');
        $response = Http::timeout(25)->post($url, [
            'collections' => ['CBERS4A-WPM-L4-DN-1'],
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
                'sensor' => 'CBERS-4A WPM',
                'captured_at' => $props['datetime'] ?? null,
                'spatial_resolution_m' => 2.0,
                'processing_level' => 'L4',
                'cloud_cover_pct' => isset($props['eo:cloud_cover']) ? (float) $props['eo:cloud_cover'] : null,
                'license' => $this->defaultLicense(),
                'attribution' => $this->defaultAttribution(),
                'bbox' => $feature['bbox'] ?? $bbox,
                'download_url' => $assets['tci']['href'] ?? $assets['red']['href'] ?? null,
                'metadata' => $props,
            ];
        }

        return $results;
    }
}
