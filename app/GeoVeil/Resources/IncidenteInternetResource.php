<?php

namespace App\GeoVeil\Resources;

use App\Models\IncidenteInternet;
use GeoVeil\PanelResource;

final class IncidenteInternetResource extends PanelResource
{
    protected static ?string $model = IncidenteInternet::class;

    protected static ?string $navigationLabel = 'Incidentes de internet';

    protected static ?string $navigationGroup = 'Internet';

    protected static ?string $slug = 'incidentes-internet';
}
