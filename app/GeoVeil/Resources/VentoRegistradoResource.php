<?php

namespace App\GeoVeil\Resources;

use App\Models\VentoRegistrado;
use GeoVeil\PanelResource;

final class VentoRegistradoResource extends PanelResource
{
    protected static ?string $model = VentoRegistrado::class;

    protected static ?string $navigationLabel = 'Ventos';

    protected static ?string $navigationGroup = 'Clima';

    protected static ?string $slug = 'ventos-registrados';
}
