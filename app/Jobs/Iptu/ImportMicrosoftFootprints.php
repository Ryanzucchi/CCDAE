<?php

namespace App\Jobs\Iptu;

use App\Models\Iptu\ReconstructionJob;
use App\Services\Iptu\BuildingConsolidationService;
use App\Services\Iptu\Sources\MicrosoftBuildingSource;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ImportMicrosoftFootprints implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public readonly array $bbox,
        public readonly ?int $distritoId = null,
        public readonly int $batchSize = 500,
        public readonly ?string $sourcePath = null,
        public readonly ?string $partitionUrl = null,
        public readonly bool $dryRun = false,
    ) {
        $this->onQueue('iptu-geo');
    }

    public function handle(MicrosoftBuildingSource $source, BuildingConsolidationService $consolidation): void
    {
        $tracker = ReconstructionJob::create([
            'job_uuid' => (string) Str::uuid(),
            'job_type' => 'import_microsoft',
            'status' => 'processando',
            'started_at' => now(),
            'payload' => [
                'bbox' => $this->bbox,
                'batch_size' => $this->batchSize,
                'dry_run' => $this->dryRun,
            ],
        ]);

        try {
            $items = $source->fetchByBbox($this->bbox, [
                'limit' => $this->batchSize,
                'source_path' => $this->sourcePath,
                'partition_url' => $this->partitionUrl,
            ]);

            $tracker->update(['total_items' => count($items)]);

            $stats = $consolidation->consolidate($items, $this->distritoId, $this->dryRun);

            $tracker->update([
                'status' => 'concluido',
                'processed_items' => $stats['processed'],
                'failed_items' => $stats['skipped'],
                'finished_at' => now(),
                'payload' => array_merge($tracker->payload ?? [], ['stats' => $stats]),
            ]);

            activity()->useLog('iptu_sync')->withProperties($stats)->log('Importação Microsoft ML Footprints concluída.');
        } catch (\Throwable $e) {
            $tracker->update([
                'status' => 'erro',
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);
            Log::error('Erro em ImportMicrosoftFootprints', ['error' => $e->getMessage()]);

            throw $e;
        }
    }
}
