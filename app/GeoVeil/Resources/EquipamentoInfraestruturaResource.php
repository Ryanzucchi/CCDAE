<?php

namespace App\GeoVeil\Resources;

use App\Models\EquipamentoInfraestrutura;
use GeoVeil\PanelResource;

final class EquipamentoInfraestruturaResource extends PanelResource
{
    protected static ?string $model = EquipamentoInfraestrutura::class;

    protected static ?string $navigationLabel = 'Equipamentos';

    protected static ?string $navigationGroup = 'Infraestrutura';

    protected static ?string $slug = 'equipamentos-infraestrutura';
}
