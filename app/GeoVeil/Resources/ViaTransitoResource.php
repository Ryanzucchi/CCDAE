<?php

namespace App\GeoVeil\Resources;

use App\Models\ViaTransito;
use GeoVeil\PanelResource;

final class ViaTransitoResource extends PanelResource
{
    protected static ?string $model = ViaTransito::class;

    protected static ?string $navigationLabel = 'Vias de trânsito';

    protected static ?string $navigationGroup = 'Trânsito';

    protected static ?string $slug = 'vias-transito';
}
