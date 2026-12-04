<?php

namespace App\Filament\Iptu\Widgets;

use App\Models\Iptu\Building;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class IptuTypologyChart extends ChartWidget
{
    protected ?string $heading = 'Distribuição por Tipologia Arquitetônica';

    protected static ?int $sort = 3;

    protected ?string $maxHeight = '260px';

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $rows = Building::query()
            ->select(DB::raw("COALESCE(typology, 'nao_informado') as label"), DB::raw('count(*) as total'))
            ->groupBy('label')
            ->orderByDesc('total')
            ->limit(8)
            ->get();

        return [
            'datasets' => [[
                'label' => 'Edificações',
                'data' => $rows->pluck('total')->map(fn ($v) => (int) $v)->all(),
                'backgroundColor' => ['#10b981', '#0ea5e9', '#f59e0b', '#8b5cf6', '#ef4444', '#64748b', '#14b8a6', '#ec4899'],
            ]],
            'labels' => $rows->pluck('label')->all(),
        ];
    }
}
