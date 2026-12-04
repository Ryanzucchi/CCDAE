<?php

namespace App\Filament\Iptu\Pages;

use App\Filament\Iptu\Widgets\IptuFloorsChart;
use App\Filament\Iptu\Widgets\IptuNeighborhoodChart;
use App\Filament\Iptu\Widgets\IptuProcessingStatusChart;
use App\Filament\Iptu\Widgets\IptuStatsOverview;
use App\Filament\Iptu\Widgets\IptuTypologyChart;
use Filament\Pages\Dashboard;

class IptuDashboard extends Dashboard
{
    protected static ?string $title = 'IPTU — Digital Twin Imobiliário';

    protected static ?string $navigationLabel = 'Visão geral';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-office-2';

    public function getWidgets(): array
    {
        return [
            IptuStatsOverview::class,
            IptuNeighborhoodChart::class,
            IptuTypologyChart::class,
            IptuFloorsChart::class,
            IptuProcessingStatusChart::class,
        ];
    }
}
