<?php

namespace App\Console\Commands\Iptu;

use App\Jobs\Iptu\ImportOvertureBuildings;
use App\Services\Geo\BoundingBox;
use App\Services\Iptu\BuildingConsolidationService;
use App\Services\Iptu\Sources\OvertureBuildingSource;
use Illuminate\Console\Command;

class SyncOvertureCommand extends Command
{
    protected $signature = 'iptu:sync-overture
        {--bbox= : Bounding box minLng,minLat,maxLng,maxLat}
        {--distrito= : ID do distrito de referência}
        {--release= : Release do Overture Maps}
        {--batch=60000 : Limite de edificações por lote}
        {--source= : Caminho local de GeoJSON para importação offline}
        {--queue : Despacha para a fila assíncrona iptu-geo}
        {--dry-run : Simula sem persistir alterações}';

    protected $description = 'Sincroniza edificações do Overture Maps (GeoParquet via DuckDB) para o módulo IPTU';

    public function handle(OvertureBuildingSource $source, BuildingConsolidationService $consolidation): int
    {
        $bbox = BoundingBox::parse((string) ($this->option('bbox') ?: '-57.70,-16.10,-57.64,-16.04'), 1.0);
        $distritoId = $this->option('distrito') ? (int) $this->option('distrito') : null;
        $release = $this->option('release') ?: null;
        $batch = max(1, (int) $this->option('batch'));
        $sourcePath = $this->option('source') ?: null;
        $dryRun = (bool) $this->option('dry-run');

        if ($this->option('queue')) {
            ImportOvertureBuildings::dispatch($bbox, $distritoId, $release, $batch, $sourcePath, $dryRun);
            $this->info('Job ImportOvertureBuildings despachado para a fila iptu-geo.');

            return self::SUCCESS;
        }

        if (! $dryRun && ! $sourcePath && \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql') {
            $exported = $source->exportToGeoJson($bbox, ['release' => $release, 'limit' => $batch]);
            try {
                $stats = $consolidation->consolidateGeoJsonViaOgr2Ogr($exported['geojson_path'], 'overture', $exported['release'], $distritoId);
            } finally {
                @unlink($exported['geojson_path']);
            }
            $this->table(array_keys($stats), [array_values($stats)]);

            return self::SUCCESS;
        }

        $items = $source->fetchByBbox($bbox, [
            'release' => $release,
            'limit' => $batch,
            'source_path' => $sourcePath,
        ]);

        $stats = $consolidation->consolidate($items, $distritoId, $dryRun);
        $this->table(array_keys($stats), [array_values($stats)]);

        return self::SUCCESS;
    }
}
