<?php

namespace App\GeoVeil\Resources;

use App\Models\PressaoAtmosferica;
use GeoVeil\PanelResource;

final class PressaoAtmosfericaResource extends PanelResource
{
    protected static ?string $model = PressaoAtmosferica::class;

    protected static ?string $navigationLabel = 'Pressão atmosférica';

    protected static ?string $navigationGroup = 'Clima';

    protected static ?string $slug = 'pressao-atmosferica';
}
