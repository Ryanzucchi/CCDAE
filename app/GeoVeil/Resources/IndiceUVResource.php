<?php

namespace App\GeoVeil\Resources;

use App\Models\IndiceUV;
use GeoVeil\PanelResource;

final class IndiceUVResource extends PanelResource
{
    protected static ?string $model = IndiceUV::class;

    protected static ?string $navigationLabel = 'Índice UV';

    protected static ?string $navigationGroup = 'Clima';

    protected static ?string $slug = 'indice-uv';
}
