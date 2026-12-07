<?php

namespace App\Console\Commands\Iptu;

use App\Jobs\Iptu\GenerateEiiSatelliteBlockJob;
use App\Models\Iptu\Block;
use App\Services\Iptu\Imagery\EiiSatelliteService;
use Illuminate\Console\Command;

class GenerateEiiSatelliteCommand extends Command
{
    protected $signature = 'iptu:generate-eii-satellite
                            {--block= : Código da quadra (ex: QDR-0001)}
                            {--distrito= : ID do distrito}
                            {--limit=5 : Quantidade máxima de quadras quando --all não for usado}
                            {--res=0.60 : Resolução base antes da IA 4x em metros/pixel}
                            {--all : Processar todas as quadras pendentes}
                            {--sync : Executar de forma síncrona em vez de enfileirar}
                            {--rebuild-mosaic : Consolidar mosaico VRT da cidade ao final}';

    protected $description = 'Gera imagery EII-satelite (fusão multi-fonte) por quadra e consolida o mosaico da cidade';

    public function handle(EiiSatelliteService $service): int
    {
        $query = Block::query()->orderByDesc('buildings_count');

        if ($blockCode = $this->option('block')) {
            $query->where('block_code', $blockCode);
        } elseif ($distritoId = $this->option('distrito')) {
            $query->where('distrito_id', (int) $distritoId);
        } elseif (! $this->option('all')) {
            $query->where('eii_imagery_status', '!=', 'concluido')
                ->limit(max(1, (int) $this->option('limit')));
        }

        $blocks = $query->get();
        $res = (float) $this->option('res');
        $sync = (bool) $this->option('sync');

        if ($blocks->isEmpty()) {
            $this->warn('Nenhuma quadra selecionada para geração EII-satelite.');
        }

        $processed = 0;
        foreach ($blocks as $idx => $block) {
            $isLast = ($idx === $blocks->count() - 1) && (bool) $this->option('rebuild-mosaic');

            if ($sync) {
                $meta = $service->generateForBlock($block, $res);
                $this->info(sprintf(
                    '[%s] OK (%dx%d px, %d KB, fontes: %s)',
                    $block->block_code,
                    $meta['width'] ?? 0,
                    $meta['height'] ?? 0,
                    (int) round(($meta['file_size_bytes'] ?? 0) / 1024),
                    implode(', ', $meta['sources_used'] ?? [])
                ));
                $processed++;
            } else {
                GenerateEiiSatelliteBlockJob::dispatch($block->id, $res, $isLast);
                $processed++;
            }
        }

        if ($sync && $this->option('rebuild-mosaic')) {
            $acq = $service->rebuildCityMosaic();
            if ($acq) {
                $this->info("Mosaico EII-satelite consolidado na aquisição #{$acq->id}.");
            }
        } elseif (! $sync && $processed > 0) {
            $this->info("{$processed} quadra(s) enfileirada(s) na fila iptu-imagery.");
        }

        return self::SUCCESS;
    }
}
