<?php

namespace App\Services\Iptu\Imagery;

use App\Services\Iptu\Imagery\Contracts\ImageryProviderInterface;

class MunicipalOrthophotoProvider implements ImageryProviderInterface
{
    public function code(): string
    {
        return 'municipal_ortho';
    }

    public function name(): string
    {
        return 'Ortofotos Municipais e Estaduais';
    }

    public function defaultLicense(): string
    {
        return 'Licença Pública Municipal/Estadual';
    }

    public function defaultAttribution(): string
    {
        return 'Prefeitura / Governo Estadual';
    }

    public function search(array $bbox, array $options = []): array
    {
        $items = [];
        $localPath = $options['source_path'] ?? null;
        $remoteUrl = $options['source_url'] ?? null;

        $paths = [];
        if ($localPath && is_file($localPath)) {
            $paths[] = $localPath;
        }

        $orthoDir = storage_path('app/private/iptu/orthophotos');
        if (is_dir($orthoDir)) {
            foreach (glob($orthoDir.'/*.{tif,tiff,TIF,TIFF}', GLOB_BRACE) ?: [] as $file) {
                if (is_file($file) && ! in_array($file, $paths, true)) {
                    $paths[] = $file;
                }
            }
        }

        foreach ($paths as $path) {
            $items[] = [
                'external_id' => basename($path),
                'sensor' => $options['sensor'] ?? 'Ortofoto Municipal/Estadual',
                'captured_at' => $options['captured_at'] ?? date('c', filemtime($path) ?: time()),
                'spatial_resolution_m' => isset($options['resolution']) ? (float) $options['resolution'] : 0.15,
                'processing_level' => 'orthorectified',
                'cloud_cover_pct' => 0.0,
                'license' => $this->defaultLicense(),
                'attribution' => $this->defaultAttribution(),
                'bbox' => $bbox,
                'download_url' => $path,
                'metadata' => ['local_file' => true],
            ];
        }

        if ($remoteUrl) {
            $items[] = [
                'external_id' => basename((string) parse_url($remoteUrl, PHP_URL_PATH)) ?: 'ortho-'.substr(md5($remoteUrl), 0, 8),
                'sensor' => $options['sensor'] ?? 'Ortofoto Pública (URL)',
                'captured_at' => $options['captured_at'] ?? now()->toIso8601String(),
                'spatial_resolution_m' => isset($options['resolution']) ? (float) $options['resolution'] : 0.25,
                'processing_level' => 'orthorectified',
                'cloud_cover_pct' => 0.0,
                'license' => $this->defaultLicense(),
                'attribution' => $this->defaultAttribution(),
                'bbox' => $bbox,
                'download_url' => $remoteUrl,
                'metadata' => ['remote_ortho' => true],
            ];
        }

        return $items;
    }
}
