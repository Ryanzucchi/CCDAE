<?php

namespace App\Console\Commands\Iptu;

use App\Models\Iptu\Building;
use App\Models\Iptu\BuildingSource;
use App\Models\Iptu\ImageryAcquisition;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckCoverageCommand extends Command
{
    protected $signature = 'iptu:check-coverage';

    protected $description = 'Verifica cobertura geográfica por fonte de dados e imagens no módulo IPTU';

    public function handle(): int
    {
        $byOrigin = Building::query()
            ->select('data_origin', DB::raw('count(*) as total'))
            ->groupBy('data_origin')
            ->get()
            ->map(fn ($r) => [$r->data_origin, $r->total])
            ->all();

        $sources = BuildingSource::query()
            ->select('provider', DB::raw('count(*) as total'))
            ->groupBy('provider')
            ->get()
            ->map(fn ($r) => ['Fonte: '.$r->provider, $r->total])
            ->all();

        $imagery = ImageryAcquisition::query()->count();

        $this->table(['Categoria / Fonte', 'Registros'], [
            ...$byOrigin,
            ...$sources,
            ['Aquisições de Imagens', $imagery],
        ]);

        return self::SUCCESS;
    }
}
