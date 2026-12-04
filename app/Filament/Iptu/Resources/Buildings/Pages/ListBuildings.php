<?php

namespace App\Filament\Iptu\Resources\Buildings\Pages;

use App\Filament\Iptu\Resources\Buildings\BuildingResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBuildings extends ListRecords
{
    protected static string $resource = BuildingResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
