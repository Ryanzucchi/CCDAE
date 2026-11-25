<?php

namespace App\GeoVeil\Resources;

use App\Models\Antena;
use GeoVeil\PanelResource;

final class AntenaResource extends PanelResource
{
    protected static ?string $model = Antena::class;

    protected static ?string $navigationLabel = 'Antenas';

    protected static ?string $navigationGroup = 'Internet';

    protected static ?string $slug = 'antenas';
}
