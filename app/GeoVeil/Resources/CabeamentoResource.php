<?php

namespace App\GeoVeil\Resources;

use App\Models\Cabeamento;
use GeoVeil\PanelResource;

final class CabeamentoResource extends PanelResource
{
    protected static ?string $model = Cabeamento::class;

    protected static ?string $navigationLabel = 'Cabeamentos';

    protected static ?string $navigationGroup = 'Infraestrutura';

    protected static ?string $slug = 'cabeamentos';
}
