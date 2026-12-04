<?php

namespace App\Console\Commands\Iptu;

use App\Jobs\Iptu\ProcessImagery;
use App\Models\Iptu\ImageryAcquisition;
use App\Services\Geo\BoundingBox;
use App\Services\Iptu\Imagery\ImageryService;
use Illuminate\Console\Command;

class ProcessImageryCommand extends Command
{
    protected $signature = 'iptu:process-imagery
        {acquisition : ID da aquisição}
        {--bbox= : Recorte opcional minLng,minLat,maxLng,maxLat}
        {--queue : Despachar para a fila iptu-imagery}';

    protected $description = 'Converte aquisição de imagem para COG com pirâmides e publica URL TiTiler';

    public function handle(ImageryService $imagery): int
    {
        $id = (int) $this->argument('acquisition');
        $clipBbox = $this->option('bbox') ? BoundingBox::parse((string) $this->option('bbox'), 2.0) : null;

        if ($this->option('queue')) {
            ProcessImagery::dispatch($id, $clipBbox);
            $this->info('Job ProcessImagery despachado para a fila iptu-imagery.');

            return self::SUCCESS;
        }

        $acquisition = ImageryAcquisition::query()->findOrFail($id);
        $asset = $imagery->processToCog($acquisition, $clipBbox);
        $this->info("COG gerado: {$asset->file_path}");

        return self::SUCCESS;
    }
}
