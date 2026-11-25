<?php

namespace App\GeoVeil\Resources;

use App\Models\TemperaturaRegistrada;
use GeoVeil\PanelResource;

final class TemperaturaRegistradaResource extends PanelResource
{
    protected static ?string $model = TemperaturaRegistrada::class;

    protected static ?string $navigationLabel = 'Temperaturas';

    protected static ?string $navigationGroup = 'Clima';

    protected static ?string $slug = 'temperaturas-registradas';
}
