<?php

namespace App\Services\Iptu\Sources;

use App\Services\Iptu\Sources\Contracts\IptuBuildingSourceInterface;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class OvertureBuildingSource implements IptuBuildingSourceInterface
{
    public function providerName(): string
    {
        return 'overture';
    }

    /**
     * Consulta Overture Maps GeoParquet via DuckDB (Spatial + HTTPFS) para o bbox informado,
     * ou lê um arquivo GeoJSON intermediário quando fornecido em $options['source_path'].
     */
    public function fetchByBbox(array $bbox, array $options = []): array
    {
        $release = (string) ($options['release'] ?? config('data_sources.iptu.overture.release', '2026-11-18.0'));
        $limit = (int) ($options['limit'] ?? config('data_sources.iptu.overture.batch_size', 500));
        $sourcePath = $options['source_path'] ?? null;

        if ($sourcePath && is_file($sourcePath)) {
            return $this->parseGeoJsonFile($sourcePath, $release, $limit);
        }

        $duckdb = (string) config('data_sources.iptu.duckdb_binary', 'duckdb');
        $tempFile = storage_path('app/iptu/overture_'.uniqid().'.geojson');
        if (! is_dir(dirname($tempFile))) {
            mkdir(dirname($tempFile), 0775, true);
        }

        $sql = $this->buildDuckDbQuery($bbox, $release, $limit, $tempFile);
        $timeout = (int) config('data_sources.iptu.overture.timeout', 300);

        $result = Process::timeout($timeout)->run([$duckdb, '-c', $sql]);
        if (! $result->successful()) {
            throw new RuntimeException('Falha ao consultar Overture Maps via DuckDB: '.$result->errorOutput());
        }

        if (! is_file($tempFile)) {
            return [];
        }

        try {
            return $this->parseGeoJsonFile($tempFile, $release, $limit);
        } finally {
            @unlink($tempFile);
        }
    }

    /**
     * Exporta Overture GeoParquet via DuckDB para GeoJSON e importa em massa no PostGIS via GDAL/ogr2ogr.
     *
     * @return array{geojson_path: string, release: string}
     */
    public function exportToGeoJson(array $bbox, array $options = []): array
    {
        $release = (string) ($options['release'] ?? config('data_sources.iptu.overture.release', '2026-11-18.0'));
        $limit = (int) ($options['limit'] ?? config('data_sources.iptu.overture.batch_size', 60000));
        $duckdb = (string) config('data_sources.iptu.duckdb_binary', 'duckdb');
        $tempFile = storage_path('app/iptu/overture_'.uniqid().'.geojson');
        if (! is_dir(dirname($tempFile))) {
            mkdir(dirname($tempFile), 0775, true);
        }

        $sql = $this->buildDuckDbQuery($bbox, $release, $limit, $tempFile);
        $timeout = (int) config('data_sources.iptu.overture.timeout', 600);
        $result = Process::timeout($timeout)->run([$duckdb, '-c', $sql]);
        if (! $result->successful()) {
            throw new RuntimeException('Falha ao consultar Overture Maps via DuckDB: '.$result->errorOutput());
        }

        return ['geojson_path' => $tempFile, 'release' => $release];
    }

    public function buildDuckDbQuery(array $bbox, string $release, int $limit, string $outputGeoJsonPath): string
    {
        [$minLng, $minLat, $maxLng, $maxLat] = array_map('floatval', $bbox);
        $baseUrl = rtrim((string) config('data_sources.iptu.overture.s3_base_url'), '/');
        $parquetGlob = "{$baseUrl}/{$release}/theme=buildings/type=building/*.parquet";
        $escapedOut = str_replace("'", "''", $outputGeoJsonPath);

        return <<<SQL
INSTALL spatial;
LOAD spatial;
INSTALL httpfs;
LOAD httpfs;
SET s3_region='us-west-2';
SET geometry_always_xy = true;
COPY (
    SELECT
        id,
        class,
        subtype,
        height,
        num_floors,
        roof_shape,
        roof_material,
        names.primary AS primary_name,
        geometry
    FROM read_parquet('{$parquetGlob}', filename=true, hive_partitioning=1)
    WHERE bbox.xmin <= {$maxLng}
      AND bbox.xmax >= {$minLng}
      AND bbox.ymin <= {$maxLat}
      AND bbox.ymax >= {$minLat}
    LIMIT {$limit}
) TO '{$escapedOut}' WITH (FORMAT GDAL, DRIVER 'GeoJSON');
SQL;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function parseGeoJsonFile(string $path, string $release, int $limit = 5000): array
    {
        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            return [];
        }

        $features = array_slice($decoded['features'] ?? [], 0, $limit);
        $items = [];

        foreach ($features as $index => $feature) {
            $geometry = $this->normalizeMultiPolygon($feature['geometry'] ?? null);
            if (! $geometry) {
                continue;
            }
            $props = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
            $sourceId = (string) ($feature['id'] ?? $props['id'] ?? 'overture:'.$index);

            $items[] = [
                'provider' => 'overture',
                'source_id' => $sourceId,
                'source_release' => $release,
                'geometry' => $geometry,
                'height_m' => isset($props['height']) && is_numeric($props['height']) ? (float) $props['height'] : null,
                'floors_count' => isset($props['num_floors']) && is_numeric($props['num_floors']) ? (int) $props['num_floors'] : null,
                'typology' => $props['class'] ?? $props['subtype'] ?? null,
                'roof_shape' => $props['roof_shape'] ?? null,
                'roof_material' => $props['roof_material'] ?? null,
                'confidence' => 0.80,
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
}
