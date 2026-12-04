<?php

namespace App\Jobs\Iptu;

use App\Services\Iptu\Imagery\ImageryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AcquireImagery implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 300;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public readonly string $providerCode,
        public readonly array $bbox,
        public readonly array $options = [],
    ) {
        $this->onQueue('iptu-imagery');
    }

    public function handle(ImageryService $imagery): void
    {
        $imagery->acquire($this->providerCode, $this->bbox, $this->options);
    }
}
