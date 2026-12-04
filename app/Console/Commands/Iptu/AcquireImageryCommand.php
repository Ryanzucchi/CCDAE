<?php

namespace App\Console\Commands\Iptu;

use App\Jobs\Iptu\AcquireImagery;
use App\Services\Geo\BoundingBox;
use App\Services\Iptu\Imagery\ImageryService;
use Illuminate\Console\Command;

class AcquireImageryCommand extends Command
{
    protected $signature = 'iptu:acquire-imagery
        {--provider=openaerialmap : Provedor (openaerialmap, cbers4a, sentinel2, municipal_ortho)}
        {--bbox= : Bounding box minLng,minLat,maxLng,maxLat}
        {--source= : Caminho local de arquivo raster (para ortofotos)}
        {--queue : Despachar para a fila iptu-imagery}';

    protected $description = 'Busca e cataloga imagens aéreas e de satélite no módulo IPTU';

    public function handle(ImageryService $imagery): int
    {
        $provider = (string) $this->option('provider');
        $bbox = BoundingBox::parse((string) ($this->option('bbox') ?: '-57.70,-16.10,-57.64,-16.04'), 2.0);
        $options = array_filter(['source_path' => $this->option('source')]);

        if ($this->option('queue')) {
            AcquireImagery::dispatch($provider, $bbox, $options);
            $this->info('Job AcquireImagery despachado para a fila iptu-imagery.');

            return self::SUCCESS;
        }

        $acquisitions = $imagery->acquire($provider, $bbox, $options);
        $this->info('Aquisições catalogadas: '.count($acquisitions));

        return self::SUCCESS;
    }
}
