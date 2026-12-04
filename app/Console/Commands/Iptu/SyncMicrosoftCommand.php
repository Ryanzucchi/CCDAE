<?php

namespace App\Console\Commands\Iptu;

use App\Jobs\Iptu\ImportMicrosoftFootprints;
use App\Services\Geo\BoundingBox;
use App\Services\Iptu\BuildingConsolidationService;
use App\Services\Iptu\Sources\MicrosoftBuildingSource;
use Illuminate\Console\Command;

class SyncMicrosoftCommand extends Command
{
    protected $signature = 'iptu:sync-microsoft
        {--bbox= : Bounding box minLng,minLat,maxLng,maxLat}
        {--distrito= : ID do distrito de referência}
        {--batch=500 : Limite de edificações por lote}
        {--source= : Caminho local de GeoJSON/GeoJSONL}
        {--url= : URL de partição Microsoft ML Footprints}
        {--queue : Despacha para a fila assíncrona iptu-geo}
        {--dry-run : Simula sem persistir alterações}';

    protected $description = 'Sincroniza footprints do Microsoft Global ML Building Footprints para o módulo IPTU';

    public function handle(MicrosoftBuildingSource $source, BuildingConsolidationService $consolidation): int
    {
        $bbox = BoundingBox::parse((string) ($this->option('bbox') ?: '-57.70,-16.10,-57.64,-16.04'), 1.0);
        $distritoId = $this->option('distrito') ? (int) $this->option('distrito') : null;
        $batch = max(1, (int) $this->option('batch'));
        $sourcePath = $this->option('source') ?: null;
        $url = $this->option('url') ?: null;
        $dryRun = (bool) $this->option('dry-run');

        if ($this->option('queue')) {
            ImportMicrosoftFootprints::dispatch($bbox, $distritoId, $batch, $sourcePath, $url, $dryRun);
            $this->info('Job ImportMicrosoftFootprints despachado para a fila iptu-geo.');

            return self::SUCCESS;
        }

        $items = $source->fetchByBbox($bbox, [
            'limit' => $batch,
            'source_path' => $sourcePath,
            'partition_url' => $url,
        ]);

        $stats = $consolidation->consolidate($items, $distritoId, $dryRun);
        $this->table(array_keys($stats), [array_values($stats)]);

        return self::SUCCESS;
    }
}
