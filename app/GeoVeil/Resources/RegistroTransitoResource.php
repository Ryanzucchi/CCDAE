<?php

namespace App\GeoVeil\Resources;

use App\Models\RegistroTransito;
use GeoVeil\PanelResource;

final class RegistroTransitoResource extends PanelResource
{
    protected static ?string $model = RegistroTransito::class;

    protected static ?string $navigationLabel = 'Registros de trânsito';

    protected static ?string $navigationGroup = 'Trânsito';

    protected static ?string $slug = 'registros-transito';
}
