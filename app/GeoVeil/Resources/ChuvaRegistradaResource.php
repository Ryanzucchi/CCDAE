<?php

namespace App\GeoVeil\Resources;

use App\Models\ChuvaRegistrada;
use GeoVeil\PanelResource;

final class ChuvaRegistradaResource extends PanelResource
{
    protected static ?string $model = ChuvaRegistrada::class;

    protected static ?string $navigationLabel = 'Chuvas registradas';

    protected static ?string $navigationGroup = 'Clima';

    protected static ?string $slug = 'chuvas-registradas';
}
