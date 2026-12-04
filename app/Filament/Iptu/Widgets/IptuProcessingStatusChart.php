<?php

namespace App\Filament\Iptu\Widgets;

use App\Models\Iptu\Building;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class IptuProcessingStatusChart extends ChartWidget
{
    protected ?string $heading = 'Situação de Processamento e Validação';

    protected static ?int $sort = 5;

    protected ?string $maxHeight = '260px';

    protected function getType(): string
    {
        return 'doughnut';
    }

    protected function getData(): array
    {
        $rows = Building::query()
            ->select(DB::raw("COALESCE(processing_status, 'pendente') as label"), DB::raw('count(*) as total'))
            ->groupBy('label')
            ->orderByDesc('total')
            ->get();

        return [
            'datasets' => [[
                'label' => 'Edificações',
                'data' => $rows->pluck('total')->map(fn ($v) => (int) $v)->all(),
                'backgroundColor' => ['#f59e0b', '#3b82f6', '#10b981', '#ef4444'],
            ]],
            'labels' => $rows->pluck('label')->all(),
        ];
    }
}
