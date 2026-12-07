<?php

namespace Tests\Feature\Iptu;

use App\Models\Iptu\Block;
use App\Models\Iptu\ImageryAcquisition;
use App\Models\Iptu\ImagerySource;
use App\Services\Iptu\Imagery\EiiSatelliteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class EiiSatelliteTest extends TestCase
{
    use RefreshDatabase;

    public function test_python_fusion_engine_combines_synthetic_rasters_into_cog(): void
    {
        $tmpDir = storage_path('framework/testing/eii_'.uniqid());
        mkdir($tmpDir, 0775, true);

        $coarseTif = "{$tmpDir}/coarse.tif";
        $hiresTif = "{$tmpDir}/hires.tif";
        $outCog = "{$tmpDir}/fused.tif";

        // Cria dois rasters GeoTIFF sintéticos em EPSG:4326 sobre Cáceres
        $pySetup = <<<'PY'
import numpy as np
from osgeo import gdal, osr

def make_tif(path, w, h, color):
    drv = gdal.GetDriverByName("GTiff")
    ds = drv.Create(path, w, h, 3, gdal.GDT_Byte)
    srs = osr.SpatialReference()
    srs.ImportFromEPSG(4326)
    ds.SetProjection(srs.ExportToWkt())
    ds.SetGeoTransform((-57.680, 0.002 / w, 0.0, -16.070, 0.0, -0.002 / h))
    for b in range(3):
        arr = np.full((h, w), color[b], dtype=np.uint8)
        ds.GetRasterBand(b + 1).WriteArray(arr)
    ds = None

import sys
make_tif(sys.argv[1], 32, 32, (80, 120, 90))
make_tif(sys.argv[2], 128, 128, (140, 150, 160))
PY;
        $setupFile = "{$tmpDir}/make_tifs.py";
        file_put_contents($setupFile, $pySetup);

        $prep = Process::run(['python3', $setupFile, $coarseTif, $hiresTif]);
        $this->assertTrue($prep->successful(), $prep->errorOutput());

        $sources = [
            ['code' => 'cbers4a', 'kind' => 'gdal', 'url' => $coarseTif, 'priority' => 40, 'weight' => 0.6, 'resolution_m' => 2.0],
            ['code' => 'openaerialmap', 'kind' => 'gdal', 'url' => $hiresTif, 'priority' => 100, 'weight' => 4.0, 'resolution_m' => 0.3],
        ];

        $run = Process::run([
            'python3',
            base_path('resources/python/eii_satellite_fuse.py'),
            '--bbox', '-57.680', '-16.072', '-57.678', '-16.070',
            '--output', $outCog,
            '--target-res', '1.5',
            '--no-ai',
            '--sources-json', json_encode($sources, JSON_THROW_ON_ERROR),
        ]);

        $this->assertTrue($run->successful(), $run->errorOutput());
        $meta = json_decode(trim($run->output()), true);
        $this->assertIsArray($meta);
        $this->assertSame(['openaerialmap'], $meta['sources_used']);
        $this->assertFileExists($outCog);

        foreach ([$coarseTif, $hiresTif, $outCog, $setupFile] as $f) {
            @unlink($f);
        }
        @rmdir($tmpDir);
    }

    public function test_eii_satellite_service_generates_block_and_rebuilds_mosaic(): void
    {
        $block = Block::create([
            'block_code' => 'Q-TEST-01',
            'neighborhood' => 'Centro',
            'area_m2' => 10000,
            'perimeter_m' => 400,
            'buildings_count' => 12,
            'built_area_m2' => 2400,
            'data_origin' => 'generated',
        ]);

        $lng = (float) config('maps.center.longitude', -57.6789);
        $lat = (float) config('maps.center.latitude', -16.0714);
        $minX = $lng - 0.001;
        $maxY = $lat + 0.001;

        $tmpTif = storage_path('framework/testing/eii_src_'.uniqid().'.tif');
        @mkdir(dirname($tmpTif), 0775, true);
        $py = 'import numpy as np; from osgeo import gdal, osr; drv=gdal.GetDriverByName("GTiff"); ds=drv.Create("'.$tmpTif.'",64,64,3,gdal.GDT_Byte); srs=osr.SpatialReference(); srs.ImportFromEPSG(4326); ds.SetProjection(srs.ExportToWkt()); ds.SetGeoTransform(('.$minX.',0.002/64,0,'.$maxY.',0,-0.002/64)); [ds.GetRasterBand(b+1).WriteArray(np.full((64,64),110+b*10,dtype=np.uint8)) for b in range(3)]; ds=None';
        $prep = Process::run(['python3', '-c', $py]);
        $this->assertTrue($prep->successful(), $prep->errorOutput());

        $service = app(EiiSatelliteService::class);
        $result = $service->generateForBlock($block, 2.0, [[
            'code' => 'openaerialmap',
            'kind' => 'gdal',
            'url' => $tmpTif,
            'priority' => 100,
            'weight' => 4.0,
            'resolution_m' => 0.3,
        ]]);

        $block->refresh();
        $this->assertSame('concluido', $block->eii_imagery_status);
        $this->assertSame(['openaerialmap'], $block->eii_sources_used);
        $this->assertNotNull($block->eii_titiler_url);
        $this->assertDatabaseHas('activity_log', ['log_name' => 'eii_satelite']);

        $acq = $service->rebuildCityMosaic();
        $this->assertInstanceOf(ImageryAcquisition::class, $acq);
        $this->assertSame('concluido', $acq->status);
        $this->assertDatabaseHas((new ImagerySource)->getTable(), ['code' => 'eii_satelite']);

        @unlink($tmpTif);
        @unlink(storage_path('app/private/'.$result['relative_path']));
    }
}
