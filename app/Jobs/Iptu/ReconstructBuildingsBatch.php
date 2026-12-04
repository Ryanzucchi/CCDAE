<?php

namespace App\Jobs\Iptu;

use App\Models\Iptu\Building;
use App\Models\Iptu\ReconstructionJob;
use App\Services\Iptu\Procedural\ProceduralBuildingGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

class ReconstructBuildingsBatch implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(
        public readonly ?int $distritoId = null,
        public readonly int $limit = 100,
        public readonly bool $onlyPending = true,
        public readonly ?int $userId = null,
    ) {
        $this->onQueue('iptu-3d');
    }

    public function handle(ProceduralBuildingGenerator $generator): void
    {
        $query = Building::query()
            ->when($this->distritoId, fn ($q) => $q->where('distrito_id', $this->distritoId))
            ->when($this->onlyPending, fn ($q) => $q->where('has_3d_model', false))
            ->limit($this->limit);

        $buildings = $query->get();

        $tracker = ReconstructionJob::create([
            'job_uuid' => (string) Str::uuid(),
            'job_type' => 'batch_3d',
            'status' => 'processando',
            'total_items' => $buildings->count(),
            'started_at' => now(),
        ]);

        $processed = 0;
        $failed = 0;

        foreach ($buildings as $building) {
            try {
                $generator->generate($building, $this->userId);
                $processed++;
            } catch (\Throwable) {
                $failed++;
            }
        }

        $tracker->update([
            'status' => $failed > 0 && $processed === 0 ? 'erro' : 'concluido',
            'processed_items' => $processed,
            'failed_items' => $failed,
            'finished_at' => now(),
        ]);
    }
}
