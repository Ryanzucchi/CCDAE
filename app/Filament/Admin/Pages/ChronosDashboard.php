<?php

namespace App\Filament\Admin\Pages;

use App\Jobs\CollectClimateData;
use App\Jobs\CollectTrafficData;
use App\Models\ChronosForecast;
use App\Models\Distrito;
use App\Services\Chronos\ChronosForecastService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class ChronosDashboard extends Page
{
    protected static ?string $navigationLabel = 'CHRONOS';

    protected static ?string $title = 'CHRONOS — Previsão Temporal & Acurácia Real';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cpu-chip';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.admin.pages.chronos-dashboard';

    public string $selectedSerie = 'temperatura';

    public string $viewMode = 'comparativo';

    public ?int $selectedDistrito = null;

    public int $horizonSteps = 12;

    public bool $showQuantileBand = true;

    public function mount(): void
    {
        // Mantém estado padrão pronto para exibição imediata.
    }

    public function setViewMode(string $mode): void
    {
        if (in_array($mode, ['real', 'chronos', 'comparativo'], true)) {
            $this->viewMode = $mode;
            $this->dispatchChartUpdate();
        }
    }

    public function updatedSelectedSerie(): void
    {
        $this->dispatchChartUpdate();
    }

    public function updatedSelectedDistrito(): void
    {
        $this->dispatchChartUpdate();
    }

    public function updatedHorizonSteps(): void
    {
        $this->dispatchChartUpdate();
    }

    public function updatedShowQuantileBand(): void
    {
        $this->dispatchChartUpdate();
    }

    public function runForecastNow(): void
    {
        try {
            $service = app(ChronosForecastService::class);
            $distrito = in_array($this->selectedSerie, ['transito_velocidade', 'transito_congestionamento'], true)
                ? null
                : $this->selectedDistrito;

            $result = $service->forecastSeries($this->selectedSerie, $distrito, $this->horizonSteps);

            if (($result['status'] ?? '') === 'ok') {
                Notification::make()
                    ->title('Previsão Chronos gerada')
                    ->body("{$result['created']} passos previstos a partir de {$result['context_points']} pontos reais.")
                    ->success()
                    ->send();
            } else {
                Notification::make()
                    ->title('Dados reais insuficientes')
                    ->body('São necessários pelo menos 2 pontos reais (não simulados) para esta série.')
                    ->warning()
                    ->send();
            }
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Erro ao consultar Chronos')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }

        $this->dispatchChartUpdate();
    }

    public function runAllSeriesNow(): void
    {
        try {
            $service = app(ChronosForecastService::class);
            $results = $service->runBatch('all', $this->horizonSteps, true);
            $okCount = collect($results)->where('status', 'ok')->count();

            Notification::make()
                ->title('Lote Chronos concluído')
                ->body("{$okCount} de " . count($results) . ' séries previstas e validadas com backtest.')
                ->success()
                ->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Erro no lote Chronos')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }

        $this->dispatchChartUpdate();
    }

    public function runBacktestNow(): void
    {
        try {
            $service = app(ChronosForecastService::class);
            $distrito = in_array($this->selectedSerie, ['transito_velocidade', 'transito_congestionamento'], true)
                ? null
                : $this->selectedDistrito;

            $result = $service->backtestSeries($this->selectedSerie, $distrito, $this->horizonSteps);

            if (($result['status'] ?? '') === 'ok') {
                Notification::make()
                    ->title('Acurácia medida com dados reais')
                    ->body("Acurácia: {$result['accuracy_pct']}% | MAE: {$result['mae']} | RMSE: {$result['rmse']} ({$result['evaluated']} pontos)")
                    ->success()
                    ->send();
            } else {
                Notification::make()
                    ->title('Backtest indisponível')
                    ->body('São necessários pelo menos 4 pontos reais para dividir treino/teste.')
                    ->warning()
                    ->send();
            }
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Erro no backtest Chronos')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }

        $this->dispatchChartUpdate();
    }

    public function collectRealDataNow(): void
    {
        try {
            CollectTrafficData::dispatch();
            CollectClimateData::dispatch();

            Notification::make()
                ->title('Coleta real enfileirada')
                ->body('Jobs de trânsito (TomTom) e clima (Open-Meteo) enviados para execução imediata com disparo automático do Chronos.')
                ->success()
                ->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->title('Falha ao enfileirar coleta')
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }

    public function getDashboardData(): array
    {
        $service = app(ChronosForecastService::class);
        $meta = $service->seriesMeta($this->selectedSerie);
        $supportsDistrito = ! in_array($this->selectedSerie, ['transito_velocidade', 'transito_congestionamento'], true);
        $distritoId = $supportsDistrito ? $this->selectedDistrito : null;

        $realPoints = $service->loadRealSeries($this->selectedSerie, $distritoId, 48);

        $forecasts = ChronosForecast::query()
            ->where('serie', $this->selectedSerie)
            ->when($distritoId !== null, fn ($q) => $q->where('scope_id', $distritoId), fn ($q) => $q->whereNull('scope_id'))
            ->orderBy('target_timestamp')
            ->limit(160)
            ->get();

        $accuracy = $service->accuracySummary($this->selectedSerie, $distritoId);
        $globalAccuracy = $service->accuracySummary(null, null);
        $health = $service->health();

        $chartPayload = $this->buildChartPayload($realPoints, $forecasts, $meta);

        $seriesSummary = [];
        foreach (ChronosForecastService::SERIES as $key => $item) {
            $sAcc = $service->accuracySummary($key, null);
            $latestForecast = ChronosForecast::query()
                ->where('serie', $key)
                ->where('is_backtest', false)
                ->whereNull('scope_id')
                ->orderByDesc('target_timestamp')
                ->first();

            $seriesSummary[] = [
                'key' => $key,
                'label' => $item['label'],
                'unit' => $item['unit'],
                'interval' => $service->intervalMinutes($key),
                'mae' => $sAcc['mae'],
                'rmse' => $sAcc['rmse'],
                'accuracy_pct' => $sAcc['accuracy_pct'],
                'coverage' => $sAcc['coverage_p10_p90_pct'],
                'evaluated' => $sAcc['evaluated'],
                'next_pred' => $latestForecast?->predicted_value,
                'next_at' => $latestForecast?->target_timestamp?->format('d/m H:i'),
            ];
        }

        return [
            'meta' => $meta,
            'supportsDistrito' => $supportsDistrito,
            'health' => $health,
            'realCount' => count($realPoints),
            'latestReal' => ! empty($realPoints) ? $realPoints[count($realPoints) - 1] : null,
            'accuracy' => $accuracy,
            'globalAccuracy' => $globalAccuracy,
            'forecasts' => $forecasts->sortByDesc('target_timestamp')->take(24)->values(),
            'seriesSummary' => $seriesSummary,
            'chartPayload' => $chartPayload,
            'allowSimulatedFallback' => (bool) config('services.chronos.allow_simulated_fallback', false),
            'distritos' => Distrito::query()->orderBy('nome')->pluck('nome', 'id')->toArray(),
            'seriesOptions' => $service->seriesOptions(),
        ];
    }

    protected function dispatchChartUpdate(): void
    {
        $data = $this->getDashboardData();
        $this->dispatch('chronos-chart-updated', payload: $data['chartPayload']);
    }

    protected function buildChartPayload(array $realPoints, $forecasts, array $meta): array
    {
        $timeline = [];

        foreach ($realPoints as $pt) {
            $key = $pt['timestamp']->format('Y-m-d H:i');
            $timeline[$key] = [
                'label' => $pt['timestamp']->format('d/m H:i'),
                'real' => round((float) $pt['value'], 2),
                'chronos' => null,
                'q10' => null,
                'q90' => null,
            ];
        }

        foreach ($forecasts as $fc) {
            $key = $fc->target_timestamp->format('Y-m-d H:i');
            if (! isset($timeline[$key])) {
                $timeline[$key] = [
                    'label' => $fc->target_timestamp->format('d/m H:i'),
                    'real' => $fc->actual_value !== null ? round((float) $fc->actual_value, 2) : null,
                    'chronos' => null,
                    'q10' => null,
                    'q90' => null,
                ];
            }
            $timeline[$key]['chronos'] = round((float) $fc->predicted_value, 2);
            $timeline[$key]['q10'] = $fc->quantile_10 !== null ? round((float) $fc->quantile_10, 2) : null;
            $timeline[$key]['q90'] = $fc->quantile_90 !== null ? round((float) $fc->quantile_90, 2) : null;
        }

        ksort($timeline);

        return [
            'viewMode' => $this->viewMode,
            'showBand' => $this->showQuantileBand,
            'unit' => $meta['unit'],
            'serieLabel' => $meta['label'],
            'labels' => array_column($timeline, 'label'),
            'real' => array_column($timeline, 'real'),
            'chronos' => array_column($timeline, 'chronos'),
            'q10' => array_column($timeline, 'q10'),
            'q90' => array_column($timeline, 'q90'),
        ];
    }
}
