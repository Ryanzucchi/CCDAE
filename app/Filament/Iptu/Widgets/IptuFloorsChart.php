<?php

namespace App\Filament\Iptu\Widgets;

use App\Models\Iptu\Building;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class IptuFloorsChart extends ChartWidget
{
    protected ?string $heading = 'Distribuição por Quantidade de Pavimentos';

    protected static ?int $sort = 4;

    protected ?string $maxHeight = '260px';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $rows = Building::query()
            ->select(DB::raw("COALESCE(CAST(floors_count AS TEXT), 'Estimado/N.I.') as label"), DB::raw('count(*) as total'))
            ->groupBy('label')
            ->orderBy('label')
            ->limit(10)
            ->get();

        return [
            'datasets' => [[
                'label' => 'Edificações',
                'data' => $rows->pluck('total')->map(fn ($v) => (int) $v)->all(),
                'backgroundColor' => '#0ea5e9',
            ]],
            'labels' => $rows->pluck('label')->all(),
        ];
    }
}
