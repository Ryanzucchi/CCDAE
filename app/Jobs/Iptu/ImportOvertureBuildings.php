<?php

namespace App\Jobs\Iptu;

use App\Models\Iptu\ReconstructionJob;
use App\Services\Iptu\BuildingConsolidationService;
use App\Services\Iptu\Sources\OvertureBuildingSource;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ImportOvertureBuildings implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public readonly array $bbox,
        public readonly ?int $distritoId = null,
        public readonly ?string $release = null,
        public readonly int $batchSize = 500,
        public readonly ?string $sourcePath = null,
        public readonly bool $dryRun = false,
    ) {
        $this->onQueue('iptu-geo');
    }

    public function handle(OvertureBuildingSource $source, BuildingConsolidationService $consolidation): void
    {
        $tracker = ReconstructionJob::create([
            'job_uuid' => (string) Str::uuid(),
            'job_type' => 'import_overture',
            'status' => 'processando',
            'started_at' => now(),
            'payload' => [
                'bbox' => $this->bbox,
                'release' => $this->release,
                'batch_size' => $this->batchSize,
                'dry_run' => $this->dryRun,
            ],
        ]);

        try {
            if (! $this->dryRun && ! $this->sourcePath && \Illuminate\Support\Facades\DB::getDriverName() === 'pgsql') {
                $exported = $source->exportToGeoJson($this->bbox, [
                    'release' => $this->release,
                    'limit' => $this->batchSize,
                ]);
                try {
                    $stats = $consolidation->consolidateGeoJsonViaOgr2Ogr($exported['geojson_path'], 'overture', $exported['release'], $this->distritoId);
                } finally {
                    @unlink($exported['geojson_path']);
                }
            } else {
                $items = $source->fetchByBbox($this->bbox, [
                    'release' => $this->release,
                    'limit' => $this->batchSize,
                    'source_path' => $this->sourcePath,
                ]);
                $tracker->update(['total_items' => count($items)]);
                $stats = $consolidation->consolidate($items, $this->distritoId, $this->dryRun);
            }

            $tracker->update([
                'status' => 'concluido',
                'total_items' => $stats['processed'],
                'processed_items' => $stats['processed'],
                'failed_items' => $stats['skipped'],
                'finished_at' => now(),
                'payload' => array_merge($tracker->payload ?? [], ['stats' => $stats]),
            ]);

            activity()->useLog('iptu_sync')->withProperties($stats)->log('Importação Overture Maps concluída.');
        } catch (\Throwable $e) {
            $tracker->update([
                'status' => 'erro',
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);
            Log::error('Erro em ImportOvertureBuildings', ['error' => $e->getMessage()]);

            throw $e;
        }
    }
}
