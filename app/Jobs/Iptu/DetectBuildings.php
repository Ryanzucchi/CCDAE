<?php

namespace App\Jobs\Iptu;

use App\Models\Iptu\ImageryAcquisition;
use App\Services\Iptu\Vision\FootprintExtractionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DetectBuildings implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(
        public readonly ?int $acquisitionId = null,
        public readonly ?string $detectionsGeoJsonPath = null,
        public readonly string $detectorName = 'building_footprint_cv',
        public readonly string $detectorVersion = '1.0',
    ) {
        $this->onQueue('iptu-imagery');
    }

    public function handle(FootprintExtractionService $extractor): void
    {
        $acquisition = $this->acquisitionId ? ImageryAcquisition::query()->find($this->acquisitionId) : null;
        $detections = [];

        if ($this->detectionsGeoJsonPath && is_file($this->detectionsGeoJsonPath)) {
            $decoded = json_decode((string) file_get_contents($this->detectionsGeoJsonPath), true);
            foreach ($decoded['features'] ?? [] as $feature) {
                $props = $feature['properties'] ?? [];
                $detections[] = [
                    'geometry' => $feature['geometry'] ?? null,
                    'confidence' => $props['confidence'] ?? 0.7,
                    'area_m2' => $props['area_m2'] ?? null,
                    'roof_shape' => $props['roof_shape'] ?? null,
                    'roof_material' => $props['roof_material'] ?? null,
                    'attributes' => $props,
                ];
            }
        }

        if ($detections !== []) {
            $extractor->ingestDetections($acquisition, $detections, $this->detectorName, $this->detectorVersion);
        }
    }
}
