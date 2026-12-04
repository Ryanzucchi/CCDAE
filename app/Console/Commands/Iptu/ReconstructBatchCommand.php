<?php

namespace App\Console\Commands\Iptu;

use App\Jobs\Iptu\ReconstructBuildingsBatch;
use App\Models\Iptu\Building;
use App\Services\Iptu\Procedural\ProceduralBuildingGenerator;
use Illuminate\Console\Command;

class ReconstructBatchCommand extends Command
{
    protected $signature = 'iptu:reconstruct-batch
        {--distrito= : ID do distrito}
        {--limit=100 : Máximo de edificações por lote}
        {--all : Incluir edificações que já possuem modelo 3D}
        {--queue : Despachar para a fila iptu-3d}
        {--dry-run : Simular sem gerar arquivos}';

    protected $description = 'Gera modelos GLB 3D em lote para edificações do módulo IPTU';

    public function handle(ProceduralBuildingGenerator $generator): int
    {
        $distritoId = $this->option('distrito') ? (int) $this->option('distrito') : null;
        $limit = max(1, (int) $this->option('limit'));
        $onlyPending = ! $this->option('all');

        if ($this->option('dry-run')) {
            $count = Building::query()
                ->when($distritoId, fn ($q) => $q->where('distrito_id', $distritoId))
                ->when($onlyPending, fn ($q) => $q->where('has_3d_model', false))
                ->limit($limit)
                ->count();
            $this->info("[dry-run] {$count} edificações seriam reconstruídas.");

            return self::SUCCESS;
        }

        if ($this->option('queue')) {
            ReconstructBuildingsBatch::dispatch($distritoId, $limit, $onlyPending);
            $this->info('Lote de reconstrução enviado para a fila iptu-3d.');

            return self::SUCCESS;
        }

        (new ReconstructBuildingsBatch($distritoId, $limit, $onlyPending))->handle($generator);
        $this->info('Lote de reconstrução 3D concluído.');

        return self::SUCCESS;
    }
}
