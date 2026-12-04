<?php

namespace App\Services\Iptu\Vision\Contracts;

use App\Models\Iptu\ImageryAcquisition;

interface BuildingDetectorInterface
{
    public function detectorName(): string;

    public function detectorVersion(): string;

    /**
     * @param  array<string, mixed>  $options
     * @return array<int, array<string, mixed>>
     */
    public function detect(ImageryAcquisition $acquisition, array $options = []): array;
}
