<?php

namespace App\Console\Commands\Iptu;

use App\Services\Iptu\Library3D\BuildingLibraryMapperService;
use Illuminate\Console\Command;

class MapBuilding3DLibraryCommand extends Command
{
    protected $signature = 'iptu:map-3d-library {--limit=0 : Quantidade máxima} {--only-unmapped : Mapear apenas edificações sem preset}';

    protected $description = 'Mapeia edificações para os modelos da Biblioteca 3D com escala e rotação calculadas pelo footprint e salvas no banco';

    public function handle(BuildingLibraryMapperService $mapper): int
    {
        $limit = (int) $this->option('limit');
        $res = $mapper->mapBuildings($limit > 0 ? $limit : null, (bool) $this->option('only-unmapped'));

        $this->info("Edificações mapeadas: {$res['mapped']}");
        foreach ($res['presets_used'] as $preset => $count) {
            $this->line(" - {$preset}: {$count}");
        }

        return self::SUCCESS;
    }
}
