<?php

namespace App\Console\Commands\Iptu;

use App\Models\Iptu\Building;
use App\Models\Iptu\BuildingMatch;
use Illuminate\Console\Command;

class AuditBuildingsCommand extends Command
{
    protected $signature = 'iptu:audit-buildings {--fail-on-review : Retorna erro se houver correspondências pendentes de revisão}';

    protected $description = 'Audita integridade, proveniência e correspondências de baixa confiança das edificações IPTU';

    public function handle(): int
    {
        $total = Building::query()->count();
        $withoutGeometry = Building::query()->whereNull('geometry')->count();
        $lowConfidence = BuildingMatch::query()->where('match_status', 'needs_review')->count();
        $missingModels = Building::query()->where('has_3d_model', false)->count();

        $this->table(
            ['Métrica', 'Total'],
            [
                ['Edificações totais', $total],
                ['Sem geometria', $withoutGeometry],
                ['Correspondências para revisão', $lowConfidence],
                ['Pendentes de modelo 3D', $missingModels],
            ]
        );

        if ($this->option('fail-on-review') && ($withoutGeometry > 0 || $lowConfidence > 0)) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
