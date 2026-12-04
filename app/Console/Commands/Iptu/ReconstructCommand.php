<?php

namespace App\Console\Commands\Iptu;

use App\Jobs\Iptu\ReconstructBuilding3D;
use App\Models\Iptu\Building;
use App\Services\Iptu\Procedural\ProceduralBuildingGenerator;
use Illuminate\Console\Command;

class ReconstructCommand extends Command
{
    protected $signature = 'iptu:reconstruct
        {building : ID da edificação}
        {--queue : Despachar para a fila iptu-3d}';

    protected $description = 'Gera ou regenera modelos GLB (LOD 1, 2, 3) para uma edificação individual';

    public function handle(ProceduralBuildingGenerator $generator): int
    {
        $id = (int) $this->argument('building');
        $building = Building::query()->findOrFail($id);

        if ($this->option('queue')) {
            ReconstructBuilding3D::dispatch($building->id);
            $this->info("Reconstrução 3D da edificação #{$building->id} enviada para a fila iptu-3d.");

            return self::SUCCESS;
        }

        $model = $generator->generate($building);
        $this->info("Modelo {$model->model_code} (v{$model->current_version}) gerado em GLB (LOD1/LOD2/LOD3).");

        return self::SUCCESS;
    }
}
