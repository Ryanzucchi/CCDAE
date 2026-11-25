<?php

namespace App\GeoVeil\Resources;

use App\Models\ParticulaAr;
use GeoVeil\PanelResource;

final class ParticulaArResource extends PanelResource
{
    protected static ?string $model = ParticulaAr::class;

    protected static ?string $navigationLabel = 'Partículas do ar';

    protected static ?string $navigationGroup = 'Clima';

    protected static ?string $slug = 'particulas-ar';
}
