<?php

namespace App\Services\Iptu\Sources;

use App\Services\Iptu\Sources\Contracts\IptuBuildingSourceInterface;
use Illuminate\Support\Facades\Http;

class MicrosoftBuildingSource implements IptuBuildingSourceInterface
{
    public function providerName(): string
    {
        return 'microsoft';
    }

    /**
     * Lê footprints do Microsoft Global ML Building Footprints a partir de arquivo local
     * (GeoJSON/GeoJSONL) ou URL de partição filtrada pelo bbox.
     */
    public function fetchByBbox(array $bbox, array $options = []): array
    {
        $limit = (int) ($options['limit'] ?? config('data_sources.iptu.microsoft.batch_size', 500));
        $sourcePath = $options['source_path'] ?? null;
        $release = (string) ($options['release'] ?? 'ms-ml-footprints');

        if ($sourcePath && is_file($sourcePath)) {
            return $this->parseFile((string) file_get_contents($sourcePath), $bbox, $release, $limit);
        }

        $partitionUrl = $options['partition_url'] ?? null;
        if (! $partitionUrl) {
            return [];
        }

        $timeout = (int) config('data_sources.iptu.microsoft.timeout', 180);
        $response = Http::timeout($timeout)->get($partitionUrl);
        if (! $response->successful()) {
            return [];
        }

        return $this->parseFile($response->body(), $bbox, $release, $limit);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function parseFile(string $content, array $bbox, string $release, int $limit): array
    {
        $decoded = json_decode($content, true);
        $features = is_array($decoded) && isset($decoded['features'])
            ? $decoded['features']
            : array_values(array_filter(array_map(
                fn (string $line) => json_decode(trim($line), true),
                preg_split('/\r\n|\r|\n/', $content) ?: []
            )));

        $items = [];
        foreach ($features as $index => $feature) {
            if (count($items) >= $limit) {
                break;
            }
            $geometry = $this->normalizeMultiPolygon($feature['geometry'] ?? null);
            if (! $geometry || ! $this->intersectsBbox($geometry, $bbox)) {
                continue;
            }
            $props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
            $hashSource = json_encode($geometry['coordinates']);
            $sourceId = (string) ($feature['id'] ?? $props['id'] ?? substr(hash('sha256', (string) $hashSource), 0, 24).'-'.$index);

            $items[] = [
                'provider' => 'microsoft',
                'source_id' => $sourceId,
                'source_release' => $release,
                'geometry' => $geometry,
                'height_m' => isset($props['height']) && is_numeric($props['height']) && (float) $props['height'] > 0 ? (float) $props['height'] : null,
                'floors_count' => null,
                'typology' => null,
                'roof_shape' => null,
                'roof_material' => null,
                'confidence' => isset($props['confidence']) && is_numeric($props['confidence']) ? (float) $props['confidence'] : 0.78,
                'raw_attributes' => $props,
            ];
        }

        return $items;
    }

    private function normalizeMultiPolygon(?array $geometry): ?array
    {
        if (! $geometry || ! isset($geometry['type'], $geometry['coordinates'])) {
            return null;
        }
        if ($geometry['type'] === 'Polygon') {
            return ['type' => 'MultiPolygon', 'coordinates' => [$geometry['coordinates']]];
        }

        return $geometry['type'] === 'MultiPolygon' ? $geometry : null;
    }

    private function intersectsBbox(array $geometry, array $bbox): bool
    {
        $points = $this->flatten($geometry['coordinates']);
        if (! $points) {
            return false;
        }

        return max(array_column($points, 0)) >= $bbox[0]
            && min(array_column($points, 0)) <= $bbox[2]
            && max(array_column($points, 1)) >= $bbox[1]
            && min(array_column($points, 1)) <= $bbox[3];
    }

    private function flatten(array $coordinates): array
    {
        if (isset($coordinates[0], $coordinates[1]) && is_numeric($coordinates[0]) && is_numeric($coordinates[1])) {
            return [[(float) $coordinates[0], (float) $coordinates[1]]];
        }

        return array_merge(...array_map(fn ($item) => is_array($item) ? $this->flatten($item) : [], $coordinates));
    }
}
