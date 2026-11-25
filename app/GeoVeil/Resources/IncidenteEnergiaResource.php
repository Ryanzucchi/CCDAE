<?php

namespace App\GeoVeil\Resources;

use App\Models\IncidenteEnergia;
use GeoVeil\PanelResource;

final class IncidenteEnergiaResource extends PanelResource
{
    protected static ?string $model = IncidenteEnergia::class;

    protected static ?string $navigationLabel = 'Incidentes de energia';

    protected static ?string $navigationGroup = 'Energia';

    protected static ?string $slug = 'incidentes-energia';
}
