<?php

namespace App\Services\Iptu\Imagery;

use App\Models\Iptu\Block;
use App\Models\Iptu\ImageryAcquisition;
use App\Models\Iptu\ImageryAsset;
use App\Models\Iptu\ImagerySource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class EiiSatelliteService
{
    public function blockBbox(Block $block, float $bufferDeg = 0.0002): ?array
    {
        if (DB::getDriverName() === 'pgsql') {
            $row = DB::selectOne(
                'SELECT ST_XMin(ext) AS minx, ST_YMin(ext) AS miny, ST_XMax(ext) AS maxx, ST_YMax(ext) AS maxy
                 FROM (SELECT ST_Extent(ST_Expand(geometry, ?)) AS ext FROM iptu.blocks WHERE id = ?) t',
                [$bufferDeg, $block->id]
            );

            if ($row && $row->minx !== null) {
                return [(float) $row->minx, (float) $row->miny, (float) $row->maxx, (float) $row->maxy];
            }

            return null;
        }

        $lng = (float) config('maps.center.longitude', -57.6789);
        $lat = (float) config('maps.center.latitude', -16.0714);

        return [$lng - 0.001, $lat - 0.001, $lng + 0.001, $lat + 0.001];
    }

    /**
     * Reúne todas as fontes de satélite/ortofoto que cobrem a quadra para fusão multi-escala.
     *
     * @return array<int, array<string, mixed>>
     */
    public function collectSourcesForBlock(Block $block, array $bbox): array
    {
        $sources = [];

        $acquisitions = ImageryAcquisition::query()
            ->with(['source:id,code,name', 'assets'])
            ->whereHas('source', fn ($q) => $q->where('code', '!=', 'eii_satelite'))
            ->whereIn('status', ['catalogada', 'concluido'])
            ->where(fn ($q) => $q->whereNull('cloud_cover_pct')->orWhere('cloud_cover_pct', '<=', 15.0))
            ->orderByRaw('CASE WHEN spatial_resolution_m IS NULL THEN 9999 ELSE spatial_resolution_m END ASC')
            ->latest('captured_at')
            ->get();

        $perProviderCount = [];
        foreach ($acquisitions as $acq) {
            if (! $this->bboxesOverlap($bbox, $acq->bbox)) {
                continue;
            }

            $code = $acq->source?->code ?? 'unknown';
            if (($perProviderCount[$code] ?? 0) >= 1) {
                continue;
            }
            $cogAsset = $acq->assets->firstWhere('role', 'cog') ?? $acq->assets->firstWhere('role', 'original');
            $url = null;
            if ($cogAsset && $cogAsset->file_path) {
                $abs = Storage::disk($cogAsset->storage_disk ?: 'local')->path($cogAsset->file_path);
                if (is_file($abs)) {
                    $url = $abs;
                }
            }
            $url ??= data_get($acq->metadata, 'download_url');
            if (! $url) {
                continue;
            }

            [$priority, $weight] = match ($code) {
                'openaerialmap' => [100, 4.5],
                'municipal_orthophoto' => [95, 4.0],
                'cbers4a' => [40, 0.7],
                'sentinel2' => [20, 0.4],
                default => [30, 0.8],
            };

            $perProviderCount[$code] = ($perProviderCount[$code] ?? 0) + 1;
            $sources[] = [
                'code' => $code,
                'kind' => 'gdal',
                'url' => $url,
                'priority' => $priority,
                'weight' => $weight,
                'resolution_m' => (float) ($acq->spatial_resolution_m ?? 10.0),
            ];
        }

        // Base contínua de contexto Esri World Imagery (zoom 18 ~0,60 m/px; fallback automático para 17/16)
        $sources[] = [
            'code' => 'esri_world_imagery',
            'kind' => 'xyz',
            'url' => 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
            'zoom' => 18,
            'priority' => 60,
            'weight' => 1.5,
            'resolution_m' => 0.60,
        ];

        return $sources;
    }

    /**
     * Gera o COG EII-satelite fundindo todas as fontes disponíveis para a quadra.
     *
     * @return array<string, mixed>
     */
    public function generateForBlock(Block $block, float $targetResM = 0.60, ?array $overrideSources = null): array
    {
        $bbox = $this->blockBbox($block);
        if (! $bbox) {
            throw new RuntimeException("Quadra {$block->block_code} não possui geometria válida.");
        }

        $block->update(['eii_imagery_status' => 'processing']);

        $sources = $overrideSources ?? $this->collectSourcesForBlock($block, $bbox);
        $disk = (string) config('data_sources.iptu.imagery.disk', 'local');
        $basePath = trim((string) config('data_sources.iptu.imagery.base_path', 'iptu/imagery'), '/');
        $relative = "{$basePath}/eii-satelite/blocks/{$block->block_code}.tif";
        $fullPath = Storage::disk($disk)->path($relative);

        if (! is_dir(dirname($fullPath))) {
            mkdir(dirname($fullPath), 0775, true);
        }

        $script = base_path('resources/python/eii_satellite_fuse.py');
        $result = Process::timeout(300)->run([
            'python3',
            $script,
            '--bbox',
            (string) $bbox[0],
            (string) $bbox[1],
            (string) $bbox[2],
            (string) $bbox[3],
            '--output',
            $fullPath,
            '--target-res',
            (string) $targetResM,
            '--sources-json',
            json_encode($sources, JSON_THROW_ON_ERROR),
        ]);

        if (! $result->successful()) {
            $block->update(['eii_imagery_status' => 'erro']);
            throw new RuntimeException("Falha na fusão EII-satelite da quadra {$block->block_code}: ".$result->errorOutput());
        }

        $meta = json_decode(trim($result->output()), true);
        if (! is_array($meta) || ! is_file($fullPath)) {
            $block->update(['eii_imagery_status' => 'erro']);
            throw new RuntimeException("Saída inválida do motor EII-satelite para {$block->block_code}.");
        }

        $titilerBase = rtrim((string) config('data_sources.iptu.imagery.titiler_url', '/titiler'), '/');
        $titilerPath = "/data/imagery/eii-satelite/blocks/{$block->block_code}.tif";
        $titilerUrl = "{$titilerBase}/cog/tiles/WebMercatorQuad/{z}/{x}/{y}.png?url=".urlencode($titilerPath);

        $block->update([
            'eii_imagery_status' => 'concluido',
            'eii_imagery_path' => $relative,
            'eii_titiler_url' => $titilerUrl,
            'eii_sources_used' => $meta['sources_used'] ?? [],
            'eii_resolution_m' => $meta['target_resolution_m'] ?? $targetResM,
            'eii_generated_at' => now(),
        ]);

        activity('eii_satelite')
            ->performedOn($block)
            ->withProperties([
                'block_code' => $block->block_code,
                'sources_used' => $meta['sources_used'] ?? [],
                'resolution_m' => $meta['target_resolution_m'] ?? $targetResM,
                'file_size_bytes' => $meta['file_size_bytes'] ?? null,
            ])
            ->log("EII-satelite gerado para quadra {$block->block_code}");

        return $meta + ['titiler_url' => $titilerUrl, 'relative_path' => $relative];
    }

    /**
     * Consolida todas as quadras EII-satelite em um mosaico VRT único para exibição contínua no TiTiler.
     */
    public function rebuildCityMosaic(): ?ImageryAcquisition
    {
        $disk = (string) config('data_sources.iptu.imagery.disk', 'local');
        $basePath = trim((string) config('data_sources.iptu.imagery.base_path', 'iptu/imagery'), '/');
        $blocksDir = Storage::disk($disk)->path("{$basePath}/eii-satelite/blocks");

        $files = glob("{$blocksDir}/*.tif") ?: [];
        if ($files === []) {
            return null;
        }

        $vrtRelative = "{$basePath}/eii-satelite/eii-satelite-city.vrt";
        $vrtFullPath = Storage::disk($disk)->path($vrtRelative);

        $listFile = "{$blocksDir}/_vrt_inputs.txt";
        file_put_contents($listFile, implode("\n", $files));

        $result = Process::timeout(120)->run([
            'gdalbuildvrt',
            '-overwrite',
            '-input_file_list',
            $listFile,
            $vrtFullPath,
        ]);
        @unlink($listFile);

        if (! $result->successful() || ! is_file($vrtFullPath)) {
            throw new RuntimeException('Falha ao consolidar mosaico VRT EII-satelite: '.$result->errorOutput());
        }

        $source = ImagerySource::query()->firstOrCreate(
            ['code' => 'eii_satelite'],
            [
                'name' => 'EII-satelite (Fusão Multi-Fonte)',
                'adapter_class' => self::class,
                'license' => 'CCDAE / Multi-Fonte (OAM + Municipal + Esri + CBERS-4A + Sentinel-2)',
                'attribution' => 'EII-satelite CCDAE',
                'requires_auth' => false,
                'is_active' => true,
            ]
        );

        $cityBbox = $this->consolidatedBbox();
        $acquisition = ImageryAcquisition::query()->updateOrCreate(
            [
                'imagery_source_id' => $source->id,
                'external_id' => 'eii-satelite-city-mosaic',
            ],
            [
                'sensor' => 'EII-FUSION',
                'captured_at' => now(),
                'spatial_resolution_m' => 0.30,
                'crs' => 'EPSG:3857',
                'processing_level' => 'L3-FUSION-COG',
                'cloud_cover_pct' => 0.0,
                'license' => $source->license,
                'attribution' => $source->attribution,
                'status' => 'concluido',
                'bbox' => $cityBbox,
                'metadata' => [
                    'blocks_count' => count($files),
                    'vrt_path' => $vrtRelative,
                ],
            ]
        );

        $titilerBase = rtrim((string) config('data_sources.iptu.imagery.titiler_url', '/titiler'), '/');
        $titilerUrl = "{$titilerBase}/cog/tiles/WebMercatorQuad/{z}/{x}/{y}.png?url=".urlencode('/data/imagery/eii-satelite/eii-satelite-city.vrt');

        ImageryAsset::query()->updateOrCreate(
            ['imagery_acquisition_id' => $acquisition->id, 'role' => 'cog'],
            [
                'format' => 'vrt',
                'storage_disk' => $disk,
                'file_path' => $vrtRelative,
                'file_size_bytes' => filesize($vrtFullPath) ?: null,
                'checksum' => hash_file('sha256', $vrtFullPath) ?: null,
                'has_pyramids' => true,
                'titiler_url' => $titilerUrl,
            ]
        );

        return $acquisition;
    }

    private function bboxesOverlap(array $a, ?array $b): bool
    {
        if (! is_array($b) || count($b) !== 4) {
            return false;
        }

        return ! ($a[2] < $b[0] || $a[0] > $b[2] || $a[3] < $b[1] || $a[1] > $b[3]);
    }

    /**
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    private function consolidatedBbox(): array
    {
        if (DB::getDriverName() === 'pgsql') {
            $row = DB::selectOne(
                "SELECT ST_XMin(ext) AS minx, ST_YMin(ext) AS miny, ST_XMax(ext) AS maxx, ST_YMax(ext) AS maxy
                 FROM (SELECT ST_Extent(geometry) AS ext FROM iptu.blocks WHERE eii_imagery_status = 'concluido') t"
            );
            if ($row && $row->minx !== null) {
                return [(float) $row->minx, (float) $row->miny, (float) $row->maxx, (float) $row->maxy];
            }
        }

        $lng = (float) config('maps.center.longitude', -57.6789);
        $lat = (float) config('maps.center.latitude', -16.0714);

        return [$lng - 0.05, $lat - 0.05, $lng + 0.05, $lat + 0.05];
    }
}
