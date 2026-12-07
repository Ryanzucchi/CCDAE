<?php

namespace App\Console\Commands\Iptu;

use App\Services\Iptu\BlockGeneratorService;
use Illuminate\Console\Command;

class GenerateBlocksCommand extends Command
{
    protected $signature = 'iptu:generate-blocks
        {--min-area=300 : Área mínima em m²}
        {--max-area=250000 : Área máxima em m²}';

    protected $description = 'Gera quadras urbanas a partir da malha viária (ST_Polygonize) e vincula edificações';

    public function handle(BlockGeneratorService $generator): int
    {
        $stats = $generator->generateFromStreets(
            (float) $this->option('min-area'),
            (float) $this->option('max-area'),
        );

        $this->info("Quadras geradas: {$stats['blocks']} | Edificações vinculadas: {$stats['linked_buildings']}");

        return self::SUCCESS;
    }
}
