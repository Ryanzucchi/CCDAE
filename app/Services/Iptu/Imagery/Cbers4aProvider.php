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
            'collections' => ['CBERS4-MUX-2M-1', 'CBERS4-WFI-16D-2'],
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
            $collection = (string) ($feature['collection'] ?? 'CBERS4');
            $downloadUrl = $assets['tci']['href']
                ?? $assets['BAND7']['href']
                ?? $assets['BAND6']['href']
                ?? $assets['BAND15']['href']
                ?? $assets['NDVI']['href']
                ?? null;

            $results[] = [
                'external_id' => (string) ($feature['id'] ?? ''),
                'sensor' => $collection,
                'captured_at' => $props['datetime'] ?? $props['start_datetime'] ?? null,
                'spatial_resolution_m' => str_contains($collection, 'MUX') ? 20.0 : 64.0,
                'processing_level' => 'L4',
                'cloud_cover_pct' => isset($props['eo:cloud_cover']) ? (float) $props['eo:cloud_cover'] : null,
                'license' => $this->defaultLicense(),
                'attribution' => $this->defaultAttribution(),
                'bbox' => $feature['bbox'] ?? $bbox,
                'download_url' => $downloadUrl,
                'metadata' => array_merge($props, ['thumbnail' => $assets['thumbnail']['href'] ?? null]),
            ];
        }

        return $results;
    }
}
