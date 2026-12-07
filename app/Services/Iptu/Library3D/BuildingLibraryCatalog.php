<?php

namespace App\Services\Iptu\Library3D;

use Illuminate\Support\Facades\File;

/**
 * Gerencia o catálogo central JSON da biblioteca 3D de imóveis (assets/buildings/catalog/models.json).
 */
class BuildingLibraryCatalog
{
    public function basePath(string $relative = ''): string
    {
        $root = base_path('assets/buildings');
        $clean = ltrim(str_replace(['..', '\\'], ['', '/'], $relative), '/');

        return $clean === '' ? $root : "{$root}/{$clean}";
    }

    public function catalogPath(): string
    {
        return $this->basePath('catalog/models.json');
    }

    /**
     * @return array<string, mixed>
     */
    public function read(): array
    {
        $path = $this->catalogPath();
        if (! File::exists($path)) {
            return $this->emptyCatalog();
        }

        $decoded = json_decode((string) File::get($path), true);

        return is_array($decoded) ? $decoded : $this->emptyCatalog();
    }

    /**
     * @param  array<string, mixed>  $catalog
     */
    public function write(array $catalog): void
    {
        File::ensureDirectoryExists(dirname($this->catalogPath()));
        File::put(
            $this->catalogPath(),
            json_encode($catalog, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n"
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listModels(
        ?string $collection = null,
        ?string $category = null,
        ?string $typology = null,
        ?string $kind = null
    ): array {
        $catalog = $this->read();
        $items = array_merge(
            array_map(fn (array $m) => $m + ['kind' => 'component'], $catalog['components'] ?? []),
            array_map(fn (array $m) => $m + ['kind' => 'preset'], $catalog['presets'] ?? []),
            array_map(fn (array $m) => $m + ['kind' => 'generated'], $catalog['generated'] ?? []),
        );

        return array_values(array_filter($items, function (array $item) use ($collection, $category, $typology, $kind): bool {
            if ($collection && ($item['collection'] ?? null) !== $collection) {
                return false;
            }
            if ($category && ($item['category'] ?? null) !== $category) {
                return false;
            }
            if ($typology && ($item['typology'] ?? null) !== $typology) {
                return false;
            }
            if ($kind && ($item['kind'] ?? null) !== $kind) {
                return false;
            }

            return true;
        }));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findModel(string $id): ?array
    {
        foreach ($this->listModels() as $item) {
            if (($item['id'] ?? null) === $id) {
                return $item;
            }
        }

        return null;
    }

    public function resolveAbsoluteGlbPath(string $id): ?string
    {
        $item = $this->findModel($id);
        $relative = $item['file'] ?? null;
        if (! $relative || str_contains($relative, '..')) {
            return null;
        }

        $abs = $this->basePath($relative);

        return File::exists($abs) ? $abs : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function emptyCatalog(): array
    {
        return [
            'schema_version' => '1.0',
            'updated_at' => now()->toIso8601String(),
            'normalization' => [
                'unit' => 'meter',
                'scale' => 1.0,
                'up_axis' => '+Y',
                'forward_axis' => '+Z',
                'pivot' => 'bottom-center',
                'format' => 'glb',
                'material_workflow' => 'pbrMetallicRoughness',
            ],
            'collections' => [
                'kenney' => [
                    'name' => 'Kenney Modular Buildings',
                    'license' => 'CC0-1.0',
                    'license_file' => 'licenses/KENNEY_CC0.txt',
                    'source_dir' => 'sources/kenney',
                ],
                'predios-brasil' => [
                    'name' => 'Prédios Brasil Low Poly',
                    'source_url' => 'https://kkyqr.itch.io/low-poly-brazil-buildings-kit',
                    'license' => 'CC-BY-4.0',
                    'license_file' => 'licenses/PREDIOS_BRASIL_LICENSE.txt',
                    'source_dir' => 'sources/predios-brasil',
                ],
                'kit-cidade' => [
                    'name' => 'Kit Cidade Low Poly',
                    'source_url' => 'https://github.com/kayquer/kit-cidade-lowpoly',
                    'license' => 'CC0-1.0 / CC-BY-4.0',
                    'license_file' => 'licenses/KIT_CIDADE_LICENSE.txt',
                    'source_dir' => 'sources/kit-cidade',
                ],
            ],
            'components' => [],
            'presets' => [],
            'generated' => [],
        ];
    }
}
