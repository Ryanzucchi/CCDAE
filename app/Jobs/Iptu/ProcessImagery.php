<?php

namespace App\Jobs\Iptu;

use App\Models\Iptu\ImageryAcquisition;
use App\Services\Iptu\Imagery\ImageryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessImagery implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(
        public readonly int $acquisitionId,
        public readonly ?array $clipBbox = null,
        public readonly bool $replaceOlder = true,
    ) {
        $this->onQueue('iptu-imagery');
    }

    public function handle(ImageryService $imagery): void
    {
        $acquisition = ImageryAcquisition::query()->findOrFail($this->acquisitionId);
        $imagery->processToCog($acquisition, $this->clipBbox, $this->replaceOlder);
    }
}
