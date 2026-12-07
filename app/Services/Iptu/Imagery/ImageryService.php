<?php

namespace App\Services\Iptu\Imagery;

use App\Jobs\Iptu\ProcessImagery;
use App\Models\Iptu\ImageryAcquisition;
use App\Models\Iptu\ImageryAsset;
use App\Models\Iptu\ImagerySource;
use App\Services\Iptu\Imagery\Contracts\ImageryProviderInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class ImageryService
{
    /** @var array<string, ImageryProviderInterface> */
    private array $providers = [];

    public function __construct(
        OpenAerialMapProvider $openAerialMap,
        Cbers4aProvider $cbers4a,
        Sentinel2Provider $sentinel2,
        MunicipalOrthophotoProvider $municipalOrtho,
    ) {
        foreach ([$openAerialMap, $cbers4a, $sentinel2, $municipalOrtho] as $provider) {
            $this->providers[$provider->code()] = $provider;
        }
    }

    public function provider(string $code): ImageryProviderInterface
    {
        if (! isset($this->providers[$code])) {
            throw new RuntimeException("Provedor de imagem desconhecido: {$code}");
        }

        return $this->providers[$code];
    }

    /**
     * Busca e cataloga aquisições de imagens georreferenciadas sem armazenar rasters no PostgreSQL.
     *
     * @return array<int, ImageryAcquisition>
     */
    public function acquire(string $providerCode, array $bbox, array $options = []): array
    {
        $adapter = $this->provider($providerCode);
        $source = ImagerySource::query()->firstOrCreate(
            ['code' => $adapter->code()],
            [
                'name' => $adapter->name(),
                'adapter_class' => $adapter::class,
                'license' => $adapter->defaultLicense(),
                'attribution' => $adapter->defaultAttribution(),
                'requires_auth' => false,
                'is_active' => true,
            ]
        );

        $items = $adapter->search($bbox, $options);
        $acquisitions = [];

        foreach ($items as $item) {
            $acquisition = ImageryAcquisition::query()->updateOrCreate(
                [
                    'imagery_source_id' => $source->id,
                    'external_id' => (string) ($item['external_id'] ?? uniqid('img_')),
                ],
                [
                    'sensor' => $item['sensor'] ?? null,
                    'captured_at' => $item['captured_at'] ?? null,
                    'spatial_resolution_m' => $item['spatial_resolution_m'] ?? null,
                    'crs' => 'EPSG:4326',
                    'processing_level' => $item['processing_level'] ?? null,
                    'cloud_cover_pct' => $item['cloud_cover_pct'] ?? null,
                    'license' => $item['license'] ?? $source->license,
                    'attribution' => $item['attribution'] ?? $source->attribution,
                    'status' => 'catalogada',
                    'bbox' => $item['bbox'] ?? $bbox,
                    'metadata' => array_merge($item['metadata'] ?? [], ['download_url' => $item['download_url'] ?? null]),
                ]
            );

            $this->persistFootprint($acquisition, $item['bbox'] ?? $bbox);

            if (! empty($options['source_path']) && is_file($options['source_path'])) {
                $this->registerOriginalFile($acquisition, $options['source_path']);
            } elseif ($acquisition->wasRecentlyCreated && ! empty($item['download_url']) && ! empty($options['auto_download'])) {
                ProcessImagery::dispatch($acquisition->id, $bbox, true);
            }

            $acquisitions[] = $acquisition;
        }

        return $acquisitions;
    }

    public function registerOriginalFile(ImageryAcquisition $acquisition, string $localFilePath): ImageryAsset
    {
        $disk = (string) config('data_sources.iptu.imagery.disk', 'local');
        $basePath = trim((string) config('data_sources.iptu.imagery.base_path', 'iptu/imagery'), '/');
        $relative = "{$basePath}/acq-{$acquisition->id}/original_".basename($localFilePath);

        Storage::disk($disk)->put($relative, file_get_contents($localFilePath));
        $fullPath = Storage::disk($disk)->path($relative);

        return ImageryAsset::query()->updateOrCreate(
            ['imagery_acquisition_id' => $acquisition->id, 'role' => 'original'],
            [
                'format' => pathinfo($localFilePath, PATHINFO_EXTENSION) ?: 'tif',
                'storage_disk' => $disk,
                'file_path' => $relative,
                'file_size_bytes' => is_file($fullPath) ? filesize($fullPath) : null,
                'checksum' => is_file($fullPath) ? hash_file('sha256', $fullPath) : null,
                'has_pyramids' => false,
            ]
        );
    }

    /**
     * Gera versão Cloud Optimized GeoTIFF (COG) com recorte opcional, compressão DEFLATE e pirâmides.
     * Suporta arquivo local original ou streaming remoto via GDAL /vsicurl/.
     */
    public function processToCog(ImageryAcquisition $acquisition, ?array $clipBbox = null, bool $replaceOlder = true): ImageryAsset
    {
        $original = $acquisition->assets()->where('role', 'original')->first();
        $downloadUrl = data_get($acquisition->metadata, 'download_url');
        $disk = $original?->storage_disk ?: (string) config('data_sources.iptu.imagery.disk', 'local');

        if ($original) {
            $srcPath = Storage::disk($disk)->path($original->file_path);
        } elseif ($downloadUrl) {
            $srcPath = '/vsicurl/'.$downloadUrl;
        } else {
            throw new RuntimeException("Aquisição #{$acquisition->id} não possui arquivo original nem URL remota.");
        }

        $basePath = trim((string) config('data_sources.iptu.imagery.base_path', 'iptu/imagery'), '/');
        $cogRelative = "{$basePath}/acq-{$acquisition->id}/cog_processed.tif";
        $cogFullPath = Storage::disk($disk)->path($cogRelative);

        if (! is_dir(dirname($cogFullPath))) {
            mkdir(dirname($cogFullPath), 0775, true);
        }

        $cmd = ['gdal_translate', '-of', 'COG', '-co', 'COMPRESS=DEFLATE', '-co', 'OVERVIEWS=IGNORE_EXISTING'];
        if ($clipBbox && count($clipBbox) === 4) {
            $cmd = array_merge($cmd, ['-projwin', (string) $clipBbox[0], (string) $clipBbox[3], (string) $clipBbox[2], (string) $clipBbox[1], '-projwin_srs', 'EPSG:4326']);
        }
        $cmd[] = $srcPath;
        $cmd[] = $cogFullPath;

        $result = Process::timeout(600)->run($cmd);
        if (! $result->successful()) {
            $acquisition->update(['status' => 'erro']);
            throw new RuntimeException('Falha ao converter para COG via GDAL: '.$result->errorOutput());
        }

        $titilerBase = rtrim((string) config('data_sources.iptu.imagery.titiler_url', '/titiler'), '/');
        $titilerContainerPath = '/data/imagery/acq-'.$acquisition->id.'/cog_processed.tif';
        $extra = strtolower((string) $acquisition->sensor) === 'uav' ? '&rescale=0,170&colormap_name=viridis' : '';
        $titilerUrl = "{$titilerBase}/cog/tiles/WebMercatorQuad/{z}/{x}/{y}.png?url=".urlencode($titilerContainerPath).$extra;

        $asset = ImageryAsset::query()->updateOrCreate(
            ['imagery_acquisition_id' => $acquisition->id, 'role' => 'cog'],
            [
                'format' => 'cog',
                'storage_disk' => $disk,
                'file_path' => $cogRelative,
                'file_size_bytes' => is_file($cogFullPath) ? filesize($cogFullPath) : null,
                'checksum' => is_file($cogFullPath) ? hash_file('sha256', $cogFullPath) : null,
                'has_pyramids' => true,
                'titiler_url' => $titilerUrl,
            ]
        );

        $acquisition->update(['status' => 'concluido']);

        if ($replaceOlder) {
            $olderAssets = ImageryAsset::query()
                ->where('role', 'cog')
                ->where('imagery_acquisition_id', '!=', $acquisition->id)
                ->whereHas('acquisition', fn ($q) => $q->where('imagery_source_id', $acquisition->imagery_source_id)->where('sensor', $acquisition->sensor))
                ->get();

            foreach ($olderAssets as $old) {
                Storage::disk($old->storage_disk)->delete($old->file_path);
                $old->delete();
            }
        }

        return $asset;
    }

    private function persistFootprint(ImageryAcquisition $acquisition, array $bbox): void
    {
        if (count($bbox) !== 4) {
            return;
        }
        [$minLng, $minLat, $maxLng, $maxLat] = array_map('floatval', $bbox);
        $polygon = [
            'type' => 'Polygon',
            'coordinates' => [[
                [$minLng, $minLat],
                [$maxLng, $minLat],
                [$maxLng, $maxLat],
                [$minLng, $maxLat],
                [$minLng, $minLat],
            ]],
        ];
        $geojson = json_encode($polygon, JSON_THROW_ON_ERROR);

        if (DB::getDriverName() === 'pgsql') {
            DB::update(
                "UPDATE {$acquisition->getTable()} SET footprint = ST_SetSRID(ST_GeomFromGeoJSON(?), 4326) WHERE id = ?",
                [$geojson, $acquisition->id]
            );
        } else {
            DB::table($acquisition->getTable())->where('id', $acquisition->id)->update(['footprint' => $geojson]);
        }
    }
}
