<?php

namespace App\Filament\Admin\Widgets;

use App\Models\Iptu\Block;
use Filament\Widgets\Widget;

class QuadrasMapWidget extends Widget
{
    protected string $view = 'filament.admin.widgets.quadras-map-widget';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 2;

    public function getSummary(): array
    {
        $totals = Block::query()
            ->selectRaw('COUNT(*) as total_blocks, COALESCE(SUM(buildings_count), 0) as total_buildings')
            ->first();

        return [
            'total_blocks' => (int) ($totals?->total_blocks ?? 0),
            'total_buildings' => (int) ($totals?->total_buildings ?? 0),
        ];
    }
}
