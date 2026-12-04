<?php

namespace App\Jobs\Iptu;

use App\Models\Iptu\Building;
use App\Services\Iptu\Procedural\ProceduralBuildingGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReconstructBuilding3D implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    /** @var array<int, int> */
    public array $backoff = [15, 60, 180];

    public function __construct(
        public readonly int $buildingId,
        public readonly ?int $userId = null,
    ) {
        $this->onQueue('iptu-3d');
    }

    public function handle(ProceduralBuildingGenerator $generator): void
    {
        $building = Building::query()->find($this->buildingId);
        if (! $building) {
            return;
        }

        $generator->generate($building, $this->userId);
    }
}
