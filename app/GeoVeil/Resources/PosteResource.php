<?php

namespace App\GeoVeil\Resources;

use App\Models\Poste;
use GeoVeil\PanelResource;

final class PosteResource extends PanelResource
{
    protected static ?string $model = Poste::class;

    protected static ?string $navigationLabel = 'Postes';

    protected static ?string $navigationGroup = 'Infraestrutura';

    protected static ?string $slug = 'postes';
}
