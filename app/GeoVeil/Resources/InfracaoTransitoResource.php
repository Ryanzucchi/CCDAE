<?php

namespace App\GeoVeil\Resources;

use App\Models\InfracaoTransito;
use GeoVeil\PanelResource;

final class InfracaoTransitoResource extends PanelResource
{
    protected static ?string $model = InfracaoTransito::class;

    protected static ?string $navigationLabel = 'Infrações';

    protected static ?string $navigationGroup = 'Trânsito';

    protected static ?string $slug = 'infracoes-transito';
}
