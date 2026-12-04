<?php

namespace App\Filament\Iptu\Widgets;

use App\Models\Iptu\Building;
use App\Models\Iptu\BuildingSource;
use App\Models\Iptu\Property;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

class IptuStatsOverview extends BaseWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        $totalBuildings = Building::query()->count();
        $withGeometry = DB::getDriverName() === 'pgsql'
            ? Building::query()->whereNotNull('geometry')->count()
            : Building::query()->whereNotNull('geometry')->count();
        $with3d = Building::query()->where('has_3d_model', true)->count();
        $pending3d = Building::query()->where('has_3d_model', false)->count();
        $estimatedArea = (float) Building::query()->sum('footprint_area_m2');
        $totalProperties = Property::query()->count();
        $districtsCovered = Building::query()->whereNotNull('distrito_id')->distinct('distrito_id')->count('distrito_id');
        $lastSourceUpdate = BuildingSource::query()->max('imported_at');

        return [
            Stat::make('Edificações Cadastradas', number_format($totalBuildings, 0, ',', '.'))
                ->description("{$totalProperties} imóveis/lotes vinculados")
                ->descriptionIcon('heroicon-m-building-office')
                ->color('primary'),

            Stat::make('Com Geometria Disponível', number_format($withGeometry, 0, ',', '.'))
                ->description($districtsCovered.' distritos com cobertura')
                ->descriptionIcon('heroicon-m-map')
                ->color('info'),

            Stat::make('Com Modelo 3D (GLB)', number_format($with3d, 0, ',', '.'))
                ->description("{$pending3d} pendentes de reconstrução")
                ->descriptionIcon('heroicon-m-cube')
                ->color($with3d > 0 ? 'success' : 'warning'),

            Stat::make('Área Construída Estimada', number_format($estimatedArea, 0, ',', '.').' m²')
                ->description($lastSourceUpdate ? 'Última fonte: '.$lastSourceUpdate : 'Nenhuma fonte importada')
                ->descriptionIcon('heroicon-m-squares-2x2')
                ->color('gray'),
        ];
    }
}
