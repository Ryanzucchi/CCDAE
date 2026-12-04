<?php

namespace App\Jobs\Iptu;

use App\Models\Iptu\Building;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ClassifyBuilding implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public readonly int $buildingId)
    {
        $this->onQueue('iptu-geo');
    }

    public function handle(): void
    {
        $building = Building::query()->find($this->buildingId);
        if (! $building || $building->data_origin === 'manual') {
            return;
        }

        $area = (float) ($building->footprint_area_m2 ?? 80);
        $floors = (int) ($building->floors_count ?? max(1, (int) round(($building->estimated_height_m ?? 3.5) / 3.0)));
        $typology = $building->typology;

        if (! $typology) {
            $typology = match (true) {
                $area >= 600 && $floors <= 2 => 'industrial',
                $area >= 350 && $floors >= 3 => 'comercial',
                default => 'residencial',
            };
        }

        $family = match ($typology) {
            'industrial' => $area >= 1200 ? 'industrial_fabrica' : 'industrial_galpao',
            'comercial' => $floors >= 3 ? 'comercial_escritorio' : 'comercial_loja',
            'hotelaria' => 'hotelaria_hotel',
            'institucional' => 'institucional_publico',
            default => $floors >= 2 ? 'residencial_sobrado' : 'residencial_terrea',
        };

        $building->update([
            'typology' => $typology,
            'architectural_family' => $family,
            'floors_count' => $building->floors_count ?? $floors,
        ]);
    }
}
