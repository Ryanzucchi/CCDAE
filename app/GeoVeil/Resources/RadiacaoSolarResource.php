<?php

namespace App\GeoVeil\Resources;

use App\Models\RadiacaoSolar;
use GeoVeil\PanelResource;

final class RadiacaoSolarResource extends PanelResource
{
    protected static ?string $model = RadiacaoSolar::class;

    protected static ?string $navigationLabel = 'Radiação solar';

    protected static ?string $navigationGroup = 'Clima';

    protected static ?string $slug = 'radiacao-solar';
}
