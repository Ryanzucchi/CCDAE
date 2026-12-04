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
        $localPath = $options['source_path'] ?? null;
        if (! $localPath || ! is_file($localPath)) {
            return [];
        }

        return [[
            'external_id' => basename($localPath),
            'sensor' => $options['sensor'] ?? 'Ortofoto Aérea',
            'captured_at' => $options['captured_at'] ?? now()->toIso8601String(),
            'spatial_resolution_m' => isset($options['resolution']) ? (float) $options['resolution'] : 0.15,
            'processing_level' => 'orthorectified',
            'cloud_cover_pct' => 0.0,
            'license' => $this->defaultLicense(),
            'attribution' => $this->defaultAttribution(),
            'bbox' => $bbox,
            'download_url' => $localPath,
            'metadata' => ['local_file' => true],
        ]];
    }
}
