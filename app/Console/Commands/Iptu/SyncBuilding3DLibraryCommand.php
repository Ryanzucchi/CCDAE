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
                $relPath = str_replace('\\', '/', $file->getRelativePathname());
                $subFolder = explode('/', $relPath)[0] ?? '';

                $isPreset = $collection === 'predios-brasil'
                    || ($collection === 'kit-cidade' && in_array($subFolder, ['residencial', 'comercial', 'publicos'], true));

                $targetRel = $isPreset
                    ? "presets/{$id}.glb"
                    : "components/details/{$id}.glb";
                $targetAbs = $catalog->basePath($targetRel);
                File::copy($file->getPathname(), $targetAbs);
                $meta = $normalizer->inspect($targetAbs);

                $typology = match ($subFolder) {
                    'comercial' => 'comercial',
                    'publicos' => 'institucional',
                    'residencial' => 'residencial',
                    default => $collection === 'predios-brasil' ? 'residencial' : 'urbano',
                };

                $entry = [
                    'id' => $id,
                    'name' => Str::headline($file->getFilenameWithoutExtension()),
                    'collection' => $collection,
                    'category' => $isPreset ? 'preset' : ($subFolder ?: 'details'),
                    'typology' => $typology,
                    'file' => $targetRel,
                    'source_file' => "sources/{$collection}/{$relPath}",
                    'dimensions_m' => $meta['dimensions_m'],
                    'pivot' => $meta['pivot'],
                    'scale_to_meters' => $meta['scale_to_meters'],
                    'file_size_bytes' => $meta['file_size_bytes'],
                    'checksum_sha256' => $meta['checksum_sha256'],
                    'instancing_ready' => true,
                ];

                if ($isPreset) {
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
                'id' => 'pb_muro_alvenaria_3m',
                'name' => 'Muro de Alvenaria Rebocado 3m (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'category' => 'walls',
                'file' => 'components/walls/pb_muro_alvenaria_3m.glb',
                'parts' => [
                    ['size' => [3.0, 1.85, 0.2], 'color' => [0.85, 0.82, 0.77, 1.0]],
                    ['size' => [3.05, 0.1, 0.26], 'offset' => [0.0, 1.85, 0.0], 'color' => [0.55, 0.56, 0.58, 1.0]],
                ],
            ],
            [
                'id' => 'pb_portao_garagem',
                'name' => 'Portão Metálico de Garagem (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'category' => 'doors',
                'file' => 'components/doors/pb_portao_garagem.glb',
                'parts' => [
                    ['size' => [3.2, 2.2, 0.12], 'color' => [0.24, 0.28, 0.34, 1.0]],
                    ['size' => [3.3, 0.18, 0.22], 'offset' => [0.0, 2.2, 0.0], 'color' => [0.82, 0.80, 0.75, 1.0]],
                ],
            ],
            [
                'id' => 'pb_portao_pedestre',
                'name' => 'Portão Social com Grade (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'category' => 'doors',
                'file' => 'components/doors/pb_portao_pedestre.glb',
                'parts' => [
                    ['size' => [1.1, 1.9, 0.1], 'color' => [0.20, 0.24, 0.30, 1.0]],
                    ['size' => [1.3, 0.16, 0.22], 'offset' => [0.0, 1.9, 0.0], 'color' => [0.82, 0.80, 0.75, 1.0]],
                ],
            ],
            [
                'id' => 'pb_varanda_colonial',
                'name' => 'Varanda / Beiral Colonial (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'category' => 'details',
                'file' => 'components/details/pb_varanda_colonial.glb',
                'parts' => [
                    ['size' => [5.0, 0.18, 2.0], 'offset' => [0.0, 2.8, 0.0], 'color' => [0.66, 0.30, 0.21, 1.0]],
                    ['size' => [0.18, 2.8, 0.18], 'offset' => [-2.2, 0.0, 0.8], 'color' => [0.88, 0.85, 0.78, 1.0]],
                    ['size' => [0.18, 2.8, 0.18], 'offset' => [2.2, 0.0, 0.8], 'color' => [0.88, 0.85, 0.78, 1.0]],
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
                'id' => 'kit_cidade_palmeira_pantanal',
                'name' => 'Palmeira Urbana Regional (Kit Cidade)',
                'collection' => 'kit-cidade',
                'category' => 'details',
                'file' => 'components/details/kit_cidade_palmeira_pantanal.glb',
                'parts' => [
                    ['size' => [0.28, 4.5, 0.28], 'color' => [0.48, 0.36, 0.24, 1.0]],
                    ['size' => [2.4, 0.7, 2.4], 'offset' => [0.0, 4.5, 0.0], 'color' => [0.14, 0.52, 0.24, 1.0]],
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
            [
                'id' => 'kit_cidade_semaforo',
                'name' => 'Semáforo Urbano (Kit Cidade)',
                'collection' => 'kit-cidade',
                'category' => 'details',
                'file' => 'components/details/kit_cidade_semaforo.glb',
                'parts' => [
                    ['size' => [0.16, 4.2, 0.16], 'color' => [0.22, 0.24, 0.28, 1.0]],
                    ['size' => [0.35, 0.9, 0.3], 'offset' => [0.0, 3.6, 0.2], 'color' => [0.14, 0.16, 0.18, 1.0]],
                ],
            ],
            [
                'id' => 'kit_cidade_ponto_onibus',
                'name' => 'Abrigo / Ponto de Ônibus (Kit Cidade)',
                'collection' => 'kit-cidade',
                'category' => 'details',
                'file' => 'components/details/kit_cidade_ponto_onibus.glb',
                'parts' => [
                    ['size' => [3.6, 0.14, 1.6], 'offset' => [0.0, 2.35, 0.0], 'color' => [0.20, 0.46, 0.68, 1.0]],
                    ['size' => [3.4, 2.2, 0.12], 'offset' => [0.0, 0.1, -0.7], 'color' => [0.76, 0.84, 0.90, 0.85]],
                    ['size' => [2.2, 0.45, 0.5], 'offset' => [0.0, 0.0, -0.2], 'color' => [0.38, 0.40, 0.44, 1.0]],
                ],
            ],
            [
                'id' => 'kit_cidade_banco_praca',
                'name' => 'Banco de Praça Urbano (Kit Cidade)',
                'collection' => 'kit-cidade',
                'category' => 'details',
                'file' => 'components/details/kit_cidade_banco_praca.glb',
                'parts' => [
                    ['size' => [1.8, 0.45, 0.55], 'color' => [0.46, 0.30, 0.18, 1.0]],
                    ['size' => [1.8, 0.5, 0.12], 'offset' => [0.0, 0.45, -0.22], 'color' => [0.46, 0.30, 0.18, 1.0]],
                ],
            ],
            [
                'id' => 'kit_cidade_trecho_rua',
                'name' => 'Trecho de Rua com Meio-Fio (Kit Cidade)',
                'collection' => 'kit-cidade',
                'category' => 'details',
                'file' => 'components/details/kit_cidade_trecho_rua.glb',
                'parts' => [
                    ['size' => [7.0, 0.08, 10.0], 'color' => [0.22, 0.24, 0.28, 1.0]],
                    ['size' => [1.5, 0.16, 10.0], 'offset' => [-4.25, 0.0, 0.0], 'color' => [0.68, 0.70, 0.72, 1.0]],
                    ['size' => [1.5, 0.16, 10.0], 'offset' => [4.25, 0.0, 0.0], 'color' => [0.68, 0.70, 0.72, 1.0]],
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
                'name' => 'Casa Térrea Brasileira com Varanda e Muro (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'typology' => 'residencial',
                'architectural_family' => 'residencial_terrea',
                'floors' => 1,
                'width_m' => 8.5,
                'depth_m' => 6.5,
                'floor_height_m' => 3.0,
                'roof_type' => 'pitched',
                'has_porch' => true,
                'has_wall_fence' => true,
                'wall_color' => [0.90, 0.86, 0.78, 1.0],
                'roof_color' => [0.68, 0.31, 0.22, 1.0],
            ],
            [
                'id' => 'pb_residencial_sobrado',
                'name' => 'Sobrado Brasileiro com Muro e Portão (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'typology' => 'residencial',
                'architectural_family' => 'residencial_sobrado',
                'floors' => 2,
                'width_m' => 9.0,
                'depth_m' => 7.5,
                'floor_height_m' => 2.9,
                'roof_type' => 'pitched',
                'has_porch' => true,
                'has_wall_fence' => true,
                'wall_color' => [0.85, 0.87, 0.90, 1.0],
                'roof_color' => [0.60, 0.28, 0.20, 1.0],
            ],
            [
                'id' => 'pb_residencial_garagem',
                'name' => 'Casa Térrea com Garagem e Portão (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'typology' => 'residencial',
                'architectural_family' => 'residencial_garagem',
                'floors' => 1,
                'width_m' => 10.0,
                'depth_m' => 7.0,
                'floor_height_m' => 3.0,
                'roof_type' => 'pitched',
                'has_porch' => false,
                'has_wall_fence' => true,
                'wall_color' => [0.91, 0.88, 0.80, 1.0],
                'roof_color' => [0.55, 0.27, 0.19, 1.0],
            ],
            [
                'id' => 'pb_residencial_plana',
                'name' => 'Casa Contemporânea Platibanda (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'typology' => 'residencial',
                'architectural_family' => 'residencial_plana',
                'floors' => 2,
                'width_m' => 9.5,
                'depth_m' => 7.0,
                'floor_height_m' => 3.0,
                'roof_type' => 'flat',
                'has_porch' => true,
                'has_wall_fence' => true,
                'wall_color' => [0.93, 0.93, 0.93, 1.0],
                'roof_color' => [0.40, 0.43, 0.48, 1.0],
            ],
            [
                'id' => 'pb_comercial_loja',
                'name' => 'Comércio Térreo / Loja de Bairro (Prédios Brasil)',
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
                'id' => 'pb_comercial_mercado',
                'name' => 'Mercado / Galpão Comercial (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'typology' => 'comercial',
                'architectural_family' => 'comercial_mercado',
                'floors' => 1,
                'width_m' => 16.0,
                'depth_m' => 12.0,
                'floor_height_m' => 4.8,
                'roof_type' => 'flat',
                'wall_color' => [0.80, 0.83, 0.86, 1.0],
                'roof_color' => [0.32, 0.36, 0.42, 1.0],
            ],
            [
                'id' => 'pb_comercial_escritorio',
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
                'id' => 'pb_hotelaria_hotel',
                'name' => 'Hotel Regional 5 Pavimentos (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'typology' => 'hotelaria',
                'architectural_family' => 'hotelaria_hotel',
                'floors' => 5,
                'width_m' => 14.0,
                'depth_m' => 10.0,
                'floor_height_m' => 3.1,
                'roof_type' => 'flat',
                'has_porch' => true,
                'wall_color' => [0.89, 0.84, 0.74, 1.0],
                'roof_color' => [0.40, 0.36, 0.32, 1.0],
            ],
            [
                'id' => 'pb_institucional_escola',
                'name' => 'Escola / Edifício Público Regional (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'typology' => 'institucional',
                'architectural_family' => 'institucional_escola',
                'floors' => 2,
                'width_m' => 15.0,
                'depth_m' => 9.0,
                'floor_height_m' => 3.4,
                'roof_type' => 'pitched',
                'has_porch' => true,
                'has_wall_fence' => true,
                'wall_color' => [0.91, 0.88, 0.78, 1.0],
                'roof_color' => [0.58, 0.30, 0.24, 1.0],
            ],
            [
                'id' => 'pb_industrial_galpao',
                'name' => 'Galpão Industrial Metálico (Prédios Brasil)',
                'collection' => 'predios-brasil',
                'typology' => 'industrial',
                'architectural_family' => 'industrial_galpao',
                'floors' => 1,
                'width_m' => 18.0,
                'depth_m' => 12.0,
                'floor_height_m' => 5.5,
                'roof_type' => 'pitched',
                'wall_color' => [0.64, 0.68, 0.72, 1.0],
                'roof_color' => [0.45, 0.48, 0.52, 1.0],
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
            [
                'id' => 'kc_esquina_comercial_urbana',
                'name' => 'Bloco Comercial de Esquina (Kit Cidade)',
                'collection' => 'kit-cidade',
                'typology' => 'comercial',
                'architectural_family' => 'comercial_loja',
                'floors' => 2,
                'width_m' => 11.0,
                'depth_m' => 11.0,
                'floor_height_m' => 3.3,
                'roof_type' => 'flat',
                'wall_color' => [0.78, 0.80, 0.84, 1.0],
                'roof_color' => [0.30, 0.34, 0.38, 1.0],
            ],
        ];
    }
}
