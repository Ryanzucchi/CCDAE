<?php

namespace App\Jobs;

use App\Services\Chronos\ChronosForecastService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class RunChronosForecastJob implements ShouldQueue, ShouldBeUnique
{
    use Queueable;

    public int $uniqueFor = 120;

    public function __construct(
        public string $group = 'all',
        public int $horizonSteps = 12,
        public bool $withBacktest = false,
    ) {}

    public function uniqueId(): string
    {
        return 'chronos-forecast-' . $this->group;
    }

    public function handle(ChronosForecastService $chronos): void
    {
        $health = $chronos->health();
        if (! ($health['reachable'] ?? false)) {
            Log::warning('Container Chronos indisponível durante RunChronosForecastJob.', $health);

            return;
        }

        $results = $chronos->runBatch($this->group, $this->horizonSteps, $this->withBacktest);

        activity()
            ->useLog('chronos_forecast')
            ->withProperties(['group' => $this->group, 'results' => $results])
            ->log("Previsões Chronos atualizadas para o grupo '{$this->group}'.");
    }
}
