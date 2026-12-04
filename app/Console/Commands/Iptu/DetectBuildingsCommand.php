<?php

namespace App\Console\Commands\Iptu;

use App\Jobs\Iptu\DetectBuildings;
use App\Models\Iptu\ImageryAcquisition;
use App\Services\Iptu\Vision\FootprintExtractionService;
use Illuminate\Console\Command;

class DetectBuildingsCommand extends Command
{
    protected $signature = 'iptu:detect-buildings
        {--acquisition= : ID da aquisição de imagem}
        {--source= : GeoJSON de detecções para ingestão e comparação}
        {--detector=building_footprint_cv : Nome do detector}
        {--queue : Despachar para a fila iptu-imagery}';

    protected $description = 'Executa ou ingere detecções de edificações por visão computacional e compara com OSM';

    public function handle(FootprintExtractionService $extractor): int
    {
        $acquisitionId = $this->option('acquisition') ? (int) $this->option('acquisition') : null;
        $sourcePath = $this->option('source') ?: null;
        $detector = (string) $this->option('detector');

        if ($this->option('queue')) {
            DetectBuildings::dispatch($acquisitionId, $sourcePath, $detector);
            $this->info('Job DetectBuildings despachado para a fila iptu-imagery.');

            return self::SUCCESS;
        }

        if (! $sourcePath || ! is_file($sourcePath)) {
            $this->warn('Nenhum arquivo de detecções fornecido (--source). Arquitetura pronta para integração de detector local/externo.');

            return self::SUCCESS;
        }

        $acquisition = $acquisitionId ? ImageryAcquisition::query()->find($acquisitionId) : null;
        $decoded = json_decode((string) file_get_contents($sourcePath), true);
        $detections = array_map(fn ($f) => [
            'geometry' => $f['geometry'] ?? null,
            'confidence' => $f['properties']['confidence'] ?? 0.7,
            'area_m2' => $f['properties']['area_m2'] ?? null,
            'roof_shape' => $f['properties']['roof_shape'] ?? null,
            'roof_material' => $f['properties']['roof_material'] ?? null,
            'attributes' => $f['properties'] ?? [],
        ], $decoded['features'] ?? []);

        $stats = $extractor->ingestDetections($acquisition, $detections, $detector);
        $this->table(array_keys($stats), [array_values($stats)]);

        return self::SUCCESS;
    }
}
