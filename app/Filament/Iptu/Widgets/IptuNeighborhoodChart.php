<?php

namespace App\Filament\Iptu\Widgets;

use App\Models\Iptu\Building;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class IptuNeighborhoodChart extends ChartWidget
{
    protected ?string $heading = 'Distribuição de Edificações por Bairro';

    protected static ?int $sort = 2;

    protected ?string $maxHeight = '260px';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $rows = Building::query()
            ->select(DB::raw("COALESCE(neighborhood, 'Sem bairro') as label"), DB::raw('count(*) as total'))
            ->groupBy('label')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        return [
            'datasets' => [[
                'label' => 'Edificações',
                'data' => $rows->pluck('total')->map(fn ($v) => (int) $v)->all(),
                'backgroundColor' => '#10b981',
            ]],
            'labels' => $rows->pluck('label')->all(),
        ];
    }
}
