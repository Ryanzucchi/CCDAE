<?php

namespace App\Console\Commands\Iptu;

use App\Services\Iptu\Library3D\BuildingGlbNormalizer;
use App\Services\Iptu\Library3D\BuildingLibraryCatalog;
use App\Services\Iptu\Library3D\ModularBuildingComposer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class SyncBuilding3DLibraryCommand extends Command
{
    protected $signature = 'iptu:sync-3d-library';

    protected $description = 'Normaliza componentes/presets 3D das coleções (Kenney, Prédios Brasil, Kit Cidade) e atualiza assets/buildings/catalog/models.json';

    public function handle(
        BuildingLibraryCatalog $catalog,
        BuildingGlbNormalizer $normalizer,
        ModularBuildingComposer $composer,
    ): int {
        foreach ([
            'sources/kenney',
            'sources/predios-brasil',
            'sources/kit-cidade',
            'components/walls',
            'components/roofs',
            'components/windows',
            'components/doors',
            'components/details',
            'presets',
            'generated',
            'catalog',
            'licenses',
        ] as $dir) {
            File::ensureDirectoryExists($catalog->basePath($dir));
        }

        $data = $catalog->emptyCatalog();
        $data['updated_at'] = now()->toIso8601String();

        // 1. Componentes modulares normalizados (Kenney + Kit Cidade)
        $components = [];
        foreach ($this->defaultComponents() as $spec) {
            $abs = $catalog->basePath($spec['file']);
            File::ensureDirectoryExists(dirname($abs));
            $glb = $normalizer->buildNormalizedGlb($spec['parts']);
            File::put($abs, $glb['binary']);
            $meta = $normalizer->inspect($abs);

            $components[] = [
                'id' => $spec['id'],
                'name' => $spec['name'],
                'collection' => $spec['collection'],
                'category' => $spec['category'],
                'file' => $spec['file'],
                'polygon_count' => $glb['polygon_count'],
                'dimensions_m' => $meta['dimensions_m'],
                'pivot' => $meta['pivot'],
                'scale_to_meters' => $meta['scale_to_meters'],
                'file_size_bytes' => $meta['file_size_bytes'],
                'checksum_sha256' => $meta['checksum_sha256'],
                'instancing_ready' => true,
            ];
        }

        // 2. Presets arquitetônicos residenciais, comerciais e urbanos (Prédios Brasil + Kit Cidade)
        $presets = [];
        foreach ($this->defaultPresets() as $spec) {
            $composed = $composer->compose($spec);
            $presetFile = "presets/{$spec['id']}.glb";
            $presetAbs = $catalog->basePath($presetFile);
            File::copy($catalog->basePath($composed['file']), $presetAbs);
            File::delete($catalog->basePath($composed['file']));

            $composed['collection'] = $spec['collection'];
            $composed['category'] = 'preset';
            $composed['file'] = $presetFile;
            $composed['architectural_family'] = $spec['architectural_family'] ?? null;
            $presets[] = $composed;
        }

        // 3. Importa e normaliza quaisquer arquivos .glb colocados manualmente em sources/{coleção}/
        foreach (['kenney', 'predios-brasil', 'kit-cidade'] as $collection) {
            $sourceDir = $catalog->basePath("sources/{$collection}");
            foreach (File::allFiles($sourceDir) as $file) {
                if (strtolower($file->getExtension()) !== 'glb') {
                    continue;
                }
                $slug = Str::slug($file->getFilenameWithoutExtension(), '_');
                $id = "{$collection}_{$slug}";
                $targetRel = $collection === 'predios-brasil'
                    ? "presets/{$id}.glb"
                    : "components/details/{$id}.glb";
                $targetAbs = $catalog->basePath($targetRel);
                File::copy($file->getPathname(), $targetAbs);
                $meta = $normalizer->inspect($targetAbs);

                $entry = [
                    'id' => $id,
                    'name' => Str::headline($file->getFilenameWithoutExtension()),
                    'collection' => $collection,
                    'category' => $collection === 'predios-brasil' ? 'preset' : 'details',
                    'typology' => $collection === 'predios-brasil' ? 'residencial' : 'urbano',
                    'file' => $targetRel,
                    'source_file' => "sources/{$collection}/".$file->getRelativePathname(),
                    'dimensions_m' => $meta['dimensions_m'],
                    'pivot' => $meta['pivot'],
                    'scale_to_meters' => $meta['scale_to_meters'],
                    'file_size_bytes' => $meta['file_size_bytes'],
                    'checksum_sha256' => $meta['checksum_sha256'],
                    'instancing_ready' => true,
                ];

                if ($collection === 'predios-brasil') {
                    $presets[] = $entry;
                } else {
                    $components[] = $entry;
                }
            }
        }

        // 4. Exemplo de edificação composta dinamicamente em generated/
        $generated = [
            $composer->compose([
                'id' => 'modular_casa_composta_01',
                'name' => 'Casa Modular Composta (Kenney)',
                'typology' => 'residencial',
                'floors' => 1,
                'width_m' => 9.0,
                'depth_m' => 7.0,
                'floor_height_m' => 3.0,
                'roof_type' => 'pitched',
                'components' => ['kenney_wall_plain_3m', 'kenney_roof_gable_6m', 'kenney_door_entry', 'kenney_window_standard'],
            ]),
        ];

        $data['components'] = $components;
        $data['presets'] = $presets;
        $data['generated'] = $generated;

        $catalog->write($data);

        $this->info(sprintf(
            'Biblioteca 3D sincronizada: %d componentes, %d presets, %d gerados.',
            count($components),
            count($presets),
            count($generated)
        ));

        return self::SUCCESS;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function defaultComponents(): array
    {
        return [
            [
                'id' => 'kenney_wall_plain_3m',
                'name' => 'Parede Modular 3m (Kenney)',
                'collection' => 'kenney',
                'category' => 'walls',
                'file' => 'components/walls/kenney_wall_plain_3m.glb',
                'parts' => [
                    ['size' => [3.0, 3.0, 0.25], 'color' => [0.89, 0.86, 0.79, 1.0]],
                ],
            ],
            [
                'id' => 'kenney_wall_corner_3m',
                'name' => 'Parede de Canto 3m (Kenney)',
                'collection' => 'kenney',
                'category' => 'walls',
                'file' => 'components/walls/kenney_wall_corner_3m.glb',
                'parts' => [
                    ['size' => [3.0, 3.0, 0.25], 'color' => [0.87, 0.84, 0.77, 1.0]],
                    ['size' => [0.25, 3.0, 3.0], 'offset' => [-1.375, 0.0, 1.375], 'color' => [0.87, 0.84, 0.77, 1.0]],
                ],
            ],
            [
                'id' => 'kenney_roof_gable_6m',
                'name' => 'Telhado Duas Águas 6m (Kenney)',
                'collection' => 'kenney',
                'category' => 'roofs',
                'file' => 'components/roofs/kenney_roof_gable_6m.glb',
                'parts' => [
                    ['shape' => 'gable', 'size' => [6.0, 1.6, 6.0], 'color' => [0.66, 0.30, 0.21, 1.0]],
                ],
            ],
            [
                'id' => 'kenney_roof_flat_6m',
                'name' => 'Laje / Platibanda 6m (Kenney)',
                'collection' => 'kenney',
                'category' => 'roofs',
                'file' => 'components/roofs/kenney_roof_flat_6m.glb',
                'parts' => [
                    ['size' => [6.0, 0.35, 6.0], 'color' => [0.42, 0.45, 0.49, 1.0]],
                ],
            ],
            [
                'id' => 'kenney_window_standard',
                'name' => 'Janela Padrão (Kenney)',
                'collection' => 'kenney',
                'category' => 'windows',
                'file' => 'components/windows/kenney_window_standard.glb',
                'parts' => [
                    ['size' => [1.2, 1.2, 0.14], 'color' => [0.95, 0.96, 0.98, 1.0]],
                    ['size' => [1.0, 1.0, 0.16], 'offset' => [0.0, 0.1, 0.0], 'color' => [0.22, 0.48, 0.68, 0.92]],
                ],
            ],
            [
                'id' => 'kenney_door_entry',
                'name' => 'Porta de Entrada (Kenney)',
                'collection' => 'kenney',
                'category' => 'doors',
                'file' => 'components/doors/kenney_door_entry.glb',
                'parts' => [
                    ['size' => [1.2, 2.2, 0.14], 'color' => [0.90, 0.90, 0.90, 1.0]],
                    ['size' => [0.95, 2.05, 0.16], 'color' => [0.36, 0.22, 0.14, 1.0]],
                ],
            ],
            [
                'id' => 'kit_cidade_arvore_urbana',
                'name' => 'Árvore Urbana Low Poly (Kit Cidade)',
                'collection' => 'kit-cidade',
                'category' => 'details',
                'file' => 'components/details/kit_cidade_arvore_urbana.glb',
                'parts' => [
                    ['size' => [0.35, 1.8, 0.35], 'color' => [0.42, 0.28, 0.16, 1.0]],
                    ['size' => [1.9, 2.2, 1.9], 'offset' => [0.0, 1.8, 0.0], 'color' => [0.16, 0.56, 0.28, 1.0]],
                ],
            ],
            [
                'id' => 'kit_cidade_poste_iluminacao',
                'name' => 'Poste de Iluminação Pública (Kit Cidade)',
                'collection' => 'kit-cidade',
                'category' => 'details',
                'file' => 'components/details/kit_cidade_poste_iluminacao.glb',
                'parts' => [
                    ['size' => [0.16, 5.2, 0.16], 'color' => [0.35, 0.39, 0.45, 1.0]],
                    ['size' => [0.9, 0.14, 0.18], 'offset' => [0.35, 5.1, 0.0], 'color' => [0.96, 0.88, 0.50, 1.0]],
                ],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function defaultPresets(): array
    {
        return [
            [
                'id' => 'pb_residencial_terrea',
                'name' => 'Casa Térrea Brasileira (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'typology' => 'residencial',
                'architectural_family' => 'residencial_terrea',
                'floors' => 1,
                'width_m' => 8.5,
                'depth_m' => 6.5,
                'floor_height_m' => 3.0,
                'roof_type' => 'pitched',
                'wall_color' => [0.90, 0.86, 0.78, 1.0],
                'roof_color' => [0.68, 0.31, 0.22, 1.0],
            ],
            [
                'id' => 'pb_residencial_sobrado',
                'name' => 'Sobrado Residencial (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'typology' => 'residencial',
                'architectural_family' => 'residencial_sobrado',
                'floors' => 2,
                'width_m' => 9.0,
                'depth_m' => 7.5,
                'floor_height_m' => 2.9,
                'roof_type' => 'pitched',
                'wall_color' => [0.85, 0.87, 0.90, 1.0],
                'roof_color' => [0.60, 0.28, 0.20, 1.0],
            ],
            [
                'id' => 'pb_comercial_loja',
                'name' => 'Comércio Térreo / Loja (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'typology' => 'comercial',
                'architectural_family' => 'comercial_loja',
                'floors' => 1,
                'width_m' => 10.0,
                'depth_m' => 8.0,
                'floor_height_m' => 3.8,
                'roof_type' => 'flat',
                'wall_color' => [0.76, 0.82, 0.88, 1.0],
                'roof_color' => [0.35, 0.38, 0.43, 1.0],
            ],
            [
                'id' => 'pb_comercial_edificio',
                'name' => 'Edifício Comercial 4 Pavimentos (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'typology' => 'comercial',
                'architectural_family' => 'comercial_escritorio',
                'floors' => 4,
                'width_m' => 12.0,
                'depth_m' => 10.0,
                'floor_height_m' => 3.2,
                'roof_type' => 'flat',
                'wall_color' => [0.68, 0.76, 0.84, 1.0],
                'roof_color' => [0.28, 0.32, 0.38, 1.0],
            ],
            [
                'id' => 'kc_predio_misto_urbano',
                'name' => 'Edifício Misto Urbano (Kit Cidade)',
                'collection' => 'kit-cidade',
                'typology' => 'misto',
                'architectural_family' => 'comercial_escritorio',
                'floors' => 3,
                'width_m' => 10.5,
                'depth_m' => 8.5,
                'floor_height_m' => 3.1,
                'roof_type' => 'flat',
                'wall_color' => [0.84, 0.80, 0.74, 1.0],
                'roof_color' => [0.34, 0.36, 0.40, 1.0],
            ],
        ];
    }
}
