<?php

namespace App\Services\Iptu\Sources\Contracts;

interface IptuBuildingSourceInterface
{
    public function providerName(): string;

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}  $bbox  [minLng, minLat, maxLng, maxLat]
     * @param  array<string, mixed>  $options
     * @return array<int, array<string, mixed>>
     */
    public function fetchByBbox(array $bbox, array $options = []): array;
}
