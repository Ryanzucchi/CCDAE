<?php

namespace App\Jobs\Iptu;

use App\Models\Iptu\Building;
use App\Models\Iptu\BuildingValidation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ValidateBuildingGeometry implements ShouldQueue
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
        if (! $building) {
            return;
        }

        $isValid = true;
        if (DB::getDriverName() === 'pgsql') {
            $row = DB::selectOne('SELECT ST_IsValid(geometry) AS valid FROM iptu.buildings WHERE id = ?', [$building->id]);
            $isValid = (bool) ($row->valid ?? false);
        }

        $newStatus = $isValid && ($building->footprint_area_m2 ?? 0) >= 4.0 ? 'validada' : 'necessita_revisao';
        if ($building->validation_status === $newStatus) {
            return;
        }

        $prev = $building->validation_status;
        $building->update(['validation_status' => $newStatus]);

        BuildingValidation::create([
            'building_id' => $building->id,
            'previous_status' => $prev,
            'new_status' => $newStatus,
            'validation_type' => 'automatic',
            'notes' => $isValid ? 'Geometria validada automaticamente.' : 'Geometria inválida ou área mínima não atingida.',
        ]);
    }
}
