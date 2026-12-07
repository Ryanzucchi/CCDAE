<?php

namespace App\Jobs\Iptu;

use App\Models\Iptu\Block;
use App\Services\Iptu\Imagery\EiiSatelliteService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateEiiSatelliteBlockJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 240;

    public function __construct(
        public readonly int $blockId,
        public readonly float $targetResM = 0.30,
        public readonly bool $rebuildMosaic = false,
    ) {
        $this->onQueue('iptu-imagery');
    }

    public function handle(EiiSatelliteService $service): void
    {
        $block = Block::query()->find($this->blockId);
        if (! $block) {
            return;
        }

        $service->generateForBlock($block, $this->targetResM);

        if ($this->rebuildMosaic) {
            $service->rebuildCityMosaic();
        }
    }
}
