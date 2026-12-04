<?php

namespace App\Services\Iptu\Imagery\Contracts;

interface ImageryProviderInterface
{
    public function code(): string;

    public function name(): string;

    public function defaultLicense(): string;

    public function defaultAttribution(): string;

    /**
     * @param  array{0: float, 1: float, 2: float, 3: float}  $bbox
     * @param  array<string, mixed>  $options
     * @return array<int, array<string, mixed>>
     */
    public function search(array $bbox, array $options = []): array;
}
