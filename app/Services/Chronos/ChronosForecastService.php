<?php

namespace App\Services\Chronos;

use App\Models\ChronosForecast;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ChronosForecastService
{
    public const SERIES = [
        'temperatura' => [
            'label' => 'Temperatura (°C)',
            'unit' => '°C',
            'group' => 'climate',
            'interval_env' => 'COLETA_DADOS_INTERVALO',
            'default_interval' => 20,
            'min_value' => -20.0,
            'max_value' => 60.0,
        ],
        'chuva' => [
            'label' => 'Precipitação (mm)',
            'unit' => 'mm',
            'group' => 'climate',
            'interval_env' => 'COLETA_DADOS_INTERVALO',
            'default_interval' => 20,
            'min_value' => 0.0,
            'max_value' => 300.0,
        ],
        'vento' => [
            'label' => 'Velocidade do Vento (km/h)',
            'unit' => 'km/h',
            'group' => 'climate',
            'interval_env' => 'COLETA_DADOS_INTERVALO',
            'default_interval' => 20,
            'min_value' => 0.0,
            'max_value' => 200.0,
        ],
        'pm25' => [
            'label' => 'Material Particulado PM2.5 (µg/m³)',
            'unit' => 'µg/m³',
            'group' => 'climate',
            'interval_env' => 'COLETA_DADOS_INTERVALO',
            'default_interval' => 20,
            'min_value' => 0.0,
            'max_value' => 1000.0,
        ],
        'transito_velocidade' => [
            'label' => 'Velocidade Média do Trânsito (km/h)',
            'unit' => 'km/h',
            'group' => 'traffic',
            'interval_env' => 'TRAFFIC_COLLECTION_INTERVAL_MINUTES',
            'default_interval' => 40,
            'min_value' => 0.0,
            'max_value' => 140.0,
        ],
        'transito_congestionamento' => [
            'label' => 'Nível de Congestionamento (%)',
            'unit' => '%',
            'group' => 'traffic',
            'interval_env' => 'TRAFFIC_COLLECTION_INTERVAL_MINUTES',
            'default_interval' => 40,
            'min_value' => 0.0,
            'max_value' => 100.0,
        ],
        'infracoes_acidentes' => [
            'label' => 'Ocorrências / Infrações de Trânsito (por hora)',
            'unit' => 'ocorrências',
            'group' => 'traffic',
            'interval_env' => null,
            'default_interval' => 60,
            'min_value' => 0.0,
            'max_value' => 1000.0,
        ],
    ];

    public function seriesOptions(): array
    {
        $options = [];
        foreach (self::SERIES as $key => $meta) {
            $options[$key] = $meta['label'];
        }

        return $options;
    }

    public function seriesMeta(string $serie): array
    {
        if (! isset(self::SERIES[$serie])) {
            throw new RuntimeException("Série Chronos desconhecida: {$serie}");
        }

        return self::SERIES[$serie];
    }

    public function intervalMinutes(string $serie): int
    {
        $meta = $this->seriesMeta($serie);
        if ($meta['interval_env'] === null) {
            return (int) $meta['default_interval'];
        }

        return max(1, (int) env($meta['interval_env'], $meta['default_interval']));
    }

    public function health(): array
    {
        $baseUrl = rtrim((string) config('services.chronos.url', 'http://chronos-chronos-1:8000'), '/');

        try {
            $response = Http::timeout(5)->acceptJson()->get("{$baseUrl}/health");
            if ($response->successful()) {
                $data = $response->json() ?? [];

                return [
                    'reachable' => true,
                    'status' => $data['status'] ?? 'ok',
                    'model' => $data['model'] ?? 'chronos-2-small',
                    'busy' => (bool) ($data['busy'] ?? false),
                    'max_context' => (int) ($data['max_context'] ?? 512),
                    'max_horizon' => (int) ($data['max_horizon'] ?? 64),
                ];
            }

            return [
                'reachable' => false,
                'status' => 'http_' . $response->status(),
                'model' => 'chronos-2-small',
                'busy' => false,
            ];
        } catch (\Throwable $e) {
            return [
                'reachable' => false,
                'status' => 'offline',
                'error' => $e->getMessage(),
                'model' => 'chronos-2-small',
                'busy' => false,
            ];
        }
    }

    /**
     * Carrega apenas dados reais/mistos coletados (nunca dados com origem_dado = 'simulado').
     *
     * @return array<int, array{timestamp: Carbon, value: float}>
     */
    public function loadRealSeries(string $serie, ?int $distritoId = null, int $limit = 180): array
    {
        $this->seriesMeta($serie);
        $limit = max(2, min(512, $limit));

        $rows = match ($serie) {
            'temperatura' => $this->queryClimateSeries('temperatura_registrada', 'temperatura', $distritoId, $limit),
            'chuva' => $this->queryClimateSeries('chuva_registrada', 'precipitacao_mm', $distritoId, $limit),
            'vento' => $this->queryClimateSeries('vento_registrado', 'velocidade', $distritoId, $limit),
            'pm25' => $this->queryClimateSeries('particulas_ar', 'pm25', $distritoId, $limit),
            'transito_velocidade' => $this->queryTrafficSeries('velocidade_media', $limit),
            'transito_congestionamento' => $this->queryTrafficSeries('indice_congestionamento', $limit),
            'infracoes_acidentes' => $this->queryInfractionsSeries($distritoId, $limit),
        };

        $points = [];
        foreach ($rows as $row) {
            if ($row->val === null) {
                continue;
            }
            $points[] = [
                'timestamp' => Carbon::parse($row->ts),
                'value' => round((float) $row->val, 4),
            ];
        }

        // Ordena cronologicamente (do mais antigo para o mais recente).
        usort($points, fn ($a, $b) => $a['timestamp']->getTimestamp() <=> $b['timestamp']->getTimestamp());

        return $points;
    }

    /**
     * Chama a API HTTP do container Chronos com retry em caso de 429 (container ocupado).
     *
     * @param  array<int, float>  $values
     */
    public function callChronos(array $values, int $horizonSteps): array
    {
        $cleanValues = array_values(array_map(fn ($v) => round((float) $v, 4), $values));
        $count = count($cleanValues);
        if ($count < 2) {
            throw new RuntimeException('Chronos requer pelo menos 2 pontos reais para gerar previsão.');
        }
        if ($count > 512) {
            $cleanValues = array_slice($cleanValues, -512);
        }

        $horizon = max(1, min(64, $horizonSteps));
        $baseUrl = rtrim((string) config('services.chronos.url', 'http://chronos-chronos-1:8000'), '/');
        $timeout = max(5, (int) config('services.chronos.timeout', 45));

        $execute = function () use ($baseUrl, $timeout, $cleanValues, $horizon): array {
            $lastException = null;
            for ($attempt = 1; $attempt <= 8; $attempt++) {
                try {
                    $response = Http::timeout($timeout)
                        ->acceptJson()
                        ->asJson()
                        ->post("{$baseUrl}/forecast", [
                            'values' => $cleanValues,
                            'prediction_length' => $horizon,
                        ]);

                    if ($response->status() === 429 && $attempt < 8) {
                        sleep(2);
                        continue;
                    }

                    if (! $response->successful()) {
                        throw new RuntimeException("Chronos retornou HTTP {$response->status()}: {$response->body()}");
                    }

                    $payload = $response->json();
                    if (! is_array($payload) || ! isset($payload['predictions']) || ! is_array($payload['predictions'])) {
                        throw new RuntimeException('Resposta inválida do serviço Chronos.');
                    }

                    return $payload;
                } catch (\Throwable $e) {
                    $lastException = $e;
                    if ($attempt < 8) {
                        sleep(2);
                    }
                }
            }

            throw new RuntimeException('Falha ao consultar Chronos: ' . ($lastException?->getMessage() ?? 'erro desconhecido'));
        };

        try {
            return Cache::lock('chronos_inference_slot', 90)->block(60, $execute);
        } catch (\Throwable $lockError) {
            return $execute();
        }
    }

    public function forecastSeries(string $serie, ?int $distritoId = null, int $horizonSteps = 12, int $contextLimit = 144): array
    {
        $meta = $this->seriesMeta($serie);
        $points = $this->loadRealSeries($serie, $distritoId, $contextLimit);
        $contextCount = count($points);

        if ($contextCount < 2) {
            return [
                'status' => 'insufficient_real_data',
                'serie' => $serie,
                'context_points' => $contextCount,
                'created' => 0,
            ];
        }

        $this->reconcileActuals($serie, $distritoId);

        $values = array_column($points, 'value');
        $lastTs = $points[$contextCount - 1]['timestamp']->copy();
        $interval = $this->intervalMinutes($serie);
        $horizon = max(1, min(64, $horizonSteps));

        $result = $this->callChronos($values, $horizon);
        $predictions = $result['predictions'];
        $quantiles = $result['quantiles'] ?? [];
        $health = $this->health();
        $modelo = $health['model'] ?? 'chronos-2-small';
        $generatedAt = now();
        $scopeType = $distritoId ? 'distrito' : 'global';

        // Remove previsões futuras anteriores ainda não realizadas para evitar duplicação na mesma janela.
        ChronosForecast::forSerie($serie)
            ->where('scope_type', $scopeType)
            ->when($distritoId !== null, fn ($q) => $q->where('scope_id', $distritoId), fn ($q) => $q->whereNull('scope_id'))
            ->where('is_backtest', false)
            ->whereNull('actual_value')
            ->where('target_timestamp', '>', $lastTs)
            ->delete();

        $rows = [];
        foreach ($predictions as $idx => $rawPred) {
            $step = $idx + 1;
            $qRow = $quantiles[$idx] ?? [null, null, null];
            $pred = $this->clampValue((float) $rawPred, $meta['min_value'], $meta['max_value']);
            $q10 = isset($qRow[0]) ? $this->clampValue((float) $qRow[0], $meta['min_value'], $meta['max_value']) : null;
            $q50 = isset($qRow[1]) ? $this->clampValue((float) $qRow[1], $meta['min_value'], $meta['max_value']) : $pred;
            $q90 = isset($qRow[2]) ? $this->clampValue((float) $qRow[2], $meta['min_value'], $meta['max_value']) : null;

            $rows[] = [
                'serie' => $serie,
                'scope_type' => $scopeType,
                'scope_id' => $distritoId,
                'modelo' => $modelo,
                'intervalo_minutos' => $interval,
                'context_points' => $contextCount,
                'horizon_steps' => $horizon,
                'step_index' => $step,
                'generated_at' => $generatedAt,
                'target_timestamp' => $lastTs->copy()->addMinutes($step * $interval),
                'predicted_value' => round($pred, 4),
                'quantile_10' => $q10 !== null ? round($q10, 4) : null,
                'quantile_50' => $q50 !== null ? round($q50, 4) : null,
                'quantile_90' => $q90 !== null ? round($q90, 4) : null,
                'actual_value' => null,
                'abs_error' => null,
                'is_backtest' => false,
                'metadata' => json_encode(['last_real_at' => $lastTs->toIso8601String()]),
                'created_at' => $generatedAt,
                'updated_at' => $generatedAt,
            ];
        }

        if (! empty($rows)) {
            DB::table(ChronosForecast::qualifiedTableForSerie($serie))->insert($rows);
        }

        return [
            'status' => 'ok',
            'serie' => $serie,
            'context_points' => $contextCount,
            'created' => count($rows),
            'last_real_at' => $lastTs->toDateTimeString(),
        ];
    }

    /**
     * Executa validação histórica (holdout backtest) em dados 100% reais para medir precisão do Chronos.
     */
    public function backtestSeries(string $serie, ?int $distritoId = null, int $horizonSteps = 12, int $contextLimit = 144): array
    {
        $meta = $this->seriesMeta($serie);
        $points = $this->loadRealSeries($serie, $distritoId, min(512, $contextLimit + $horizonSteps));
        $total = count($points);

        if ($total < 4) {
            return [
                'status' => 'insufficient_real_data',
                'serie' => $serie,
                'evaluated' => 0,
            ];
        }

        $holdout = min($horizonSteps, max(2, intdiv($total, 3)));
        if ($total - $holdout < 2) {
            $holdout = $total - 2;
        }

        $trainPoints = array_slice($points, 0, $total - $holdout);
        $testPoints = array_slice($points, $total - $holdout);
        $trainValues = array_column($trainPoints, 'value');

        $result = $this->callChronos($trainValues, count($testPoints));
        $predictions = $result['predictions'];
        $quantiles = $result['quantiles'] ?? [];
        $interval = $this->intervalMinutes($serie);
        $generatedAt = now();
        $scopeType = $distritoId ? 'distrito' : 'global';

        ChronosForecast::forSerie($serie)
            ->where('scope_type', $scopeType)
            ->when($distritoId !== null, fn ($q) => $q->where('scope_id', $distritoId), fn ($q) => $q->whereNull('scope_id'))
            ->where('is_backtest', true)
            ->delete();

        $rows = [];
        $absErrors = [];
        $sqErrors = [];
        $actuals = [];

        foreach ($testPoints as $idx => $actualPoint) {
            if (! isset($predictions[$idx])) {
                continue;
            }
            $pred = $this->clampValue((float) $predictions[$idx], $meta['min_value'], $meta['max_value']);
            $actual = (float) $actualPoint['value'];
            $err = abs($actual - $pred);
            $absErrors[] = $err;
            $sqErrors[] = $err * $err;
            $actuals[] = $actual;

            $qRow = $quantiles[$idx] ?? [null, null, null];
            $q10 = isset($qRow[0]) ? $this->clampValue((float) $qRow[0], $meta['min_value'], $meta['max_value']) : null;
            $q50 = isset($qRow[1]) ? $this->clampValue((float) $qRow[1], $meta['min_value'], $meta['max_value']) : $pred;
            $q90 = isset($qRow[2]) ? $this->clampValue((float) $qRow[2], $meta['min_value'], $meta['max_value']) : null;

            $rows[] = [
                'serie' => $serie,
                'scope_type' => $scopeType,
                'scope_id' => $distritoId,
                'modelo' => 'chronos-2-small',
                'intervalo_minutos' => $interval,
                'context_points' => count($trainPoints),
                'horizon_steps' => count($testPoints),
                'step_index' => $idx + 1,
                'generated_at' => $generatedAt,
                'target_timestamp' => $actualPoint['timestamp'],
                'predicted_value' => round($pred, 4),
                'quantile_10' => $q10 !== null ? round($q10, 4) : null,
                'quantile_50' => $q50 !== null ? round($q50, 4) : null,
                'quantile_90' => $q90 !== null ? round($q90, 4) : null,
                'actual_value' => round($actual, 4),
                'abs_error' => round($err, 4),
                'is_backtest' => true,
                'metadata' => json_encode(['backtest_holdout' => count($testPoints)]),
                'created_at' => $generatedAt,
                'updated_at' => $generatedAt,
            ];
        }

        if (! empty($rows)) {
            DB::table(ChronosForecast::qualifiedTableForSerie($serie))->insert($rows);
        }

        $metrics = $this->computeErrorMetrics($actuals, $absErrors, $sqErrors);

        return array_merge([
            'status' => 'ok',
            'serie' => $serie,
            'evaluated' => count($rows),
        ], $metrics);
    }

    /**
     * Reconcilia previsões passadas ainda sem actual_value com dados reais que chegaram depois.
     */
    public function reconcileActuals(?string $serie = null, ?int $distritoId = null): int
    {
        $seriesList = $serie ? [$serie] : array_keys(self::SERIES);
        $updated = 0;

        foreach ($seriesList as $s) {
            $pending = ChronosForecast::forSerie($s)
                ->where('is_backtest', false)
                ->whereNull('actual_value')
                ->where('target_timestamp', '<=', now())
                ->when($distritoId !== null, fn ($q) => $q->where('scope_id', $distritoId))
                ->get();

            if ($pending->isEmpty()) {
                continue;
            }

            $realPoints = $this->loadRealSeries($s, $distritoId, 300);
            if (empty($realPoints)) {
                continue;
            }

            $toleranceSeconds = max(600, intdiv($this->intervalMinutes($s) * 60, 2));

            foreach ($pending as $forecast) {
                $targetEpoch = $forecast->target_timestamp->getTimestamp();
                $bestPoint = null;
                $bestDiff = PHP_INT_MAX;

                foreach ($realPoints as $pt) {
                    $diff = abs($pt['timestamp']->getTimestamp() - $targetEpoch);
                    if ($diff <= $toleranceSeconds && $diff < $bestDiff) {
                        $bestDiff = $diff;
                        $bestPoint = $pt;
                    }
                }

                if ($bestPoint !== null) {
                    $actual = (float) $bestPoint['value'];
                    $forecast->actual_value = round($actual, 4);
                    $forecast->abs_error = round(abs($actual - (float) $forecast->predicted_value), 4);
                    $forecast->save();
                    $updated++;
                }
            }
        }

        return $updated;
    }

    public function accuracySummary(?string $serie = null, ?int $distritoId = null): array
    {
        $seriesList = $serie !== null ? [$serie] : array_keys(self::SERIES);
        $rows = collect();

        foreach ($seriesList as $s) {
            try {
                $part = ChronosForecast::forSerie($s)
                    ->whereNotNull('actual_value')
                    ->when($distritoId !== null, fn ($q) => $q->where('scope_id', $distritoId), fn ($q) => $q->whereNull('scope_id'))
                    ->get(['serie', 'actual_value', 'predicted_value', 'abs_error', 'quantile_10', 'quantile_90', 'is_backtest']);
                $rows = $rows->concat($part);
            } catch (\Throwable) {
                // Em testes isolados, apenas as tabelas criadas no setUp existem.
            }
        }

        if ($rows->isEmpty()) {
            return [
                'evaluated' => 0,
                'mae' => null,
                'rmse' => null,
                'accuracy_pct' => null,
                'coverage_p10_p90_pct' => null,
            ];
        }

        $actuals = [];
        $absErrors = [];
        $sqErrors = [];
        $inBand = 0;
        $bandCount = 0;

        foreach ($rows as $row) {
            $actual = (float) $row->actual_value;
            $pred = (float) $row->predicted_value;
            $err = $row->abs_error !== null ? (float) $row->abs_error : abs($actual - $pred);
            $actuals[] = $actual;
            $absErrors[] = $err;
            $sqErrors[] = $err * $err;

            if ($row->quantile_10 !== null && $row->quantile_90 !== null) {
                $bandCount++;
                if ($actual >= (float) $row->quantile_10 && $actual <= (float) $row->quantile_90) {
                    $inBand++;
                }
            }
        }

        $metrics = $this->computeErrorMetrics($actuals, $absErrors, $sqErrors);
        $metrics['evaluated'] = $rows->count();
        $metrics['coverage_p10_p90_pct'] = $bandCount > 0 ? round(($inBand / $bandCount) * 100, 1) : null;

        return $metrics;
    }

    public function runBatch(string $group = 'all', int $horizonSteps = 12, bool $withBacktest = false): array
    {
        $results = [];

        foreach (self::SERIES as $serie => $meta) {
            if ($group !== 'all' && $meta['group'] !== $group) {
                continue;
            }

            try {
                $results[$serie] = $this->forecastSeries($serie, null, $horizonSteps);
                if ($withBacktest) {
                    $results[$serie]['backtest'] = $this->backtestSeries($serie, null, $horizonSteps);
                }
            } catch (\Throwable $e) {
                Log::warning("Falha ao executar Chronos para série {$serie}", ['erro' => $e->getMessage()]);
                $results[$serie] = [
                    'status' => 'error',
                    'error' => $e->getMessage(),
                ];
            }
        }

        return $results;
    }

    protected function queryClimateSeries(string $table, string $column, ?int $distritoId, int $limit): array
    {
        $fqtn = $this->qualifiedTable('climate', $table);

        return DB::table($fqtn)
            ->selectRaw("timestamp as ts, AVG({$column}) as val")
            ->where('origem_dado', 'real')
            ->whereNotNull($column)
            ->when($distritoId !== null, fn ($q) => $q->where('distrito_id', $distritoId))
            ->groupBy('timestamp')
            ->orderByDesc('timestamp')
            ->limit($limit)
            ->get()
            ->all();
    }

    protected function queryTrafficSeries(string $column, int $limit): array
    {
        $fqtn = $this->qualifiedTable('mobility', 'registro_transitos');

        return DB::table($fqtn)
            ->selectRaw("timestamp as ts, AVG({$column}) as val")
            ->whereIn('origem_dado', ['real', 'misto'])
            ->whereNotNull($column)
            ->groupBy('timestamp')
            ->orderByDesc('timestamp')
            ->limit($limit)
            ->get()
            ->all();
    }

    protected function queryInfractionsSeries(?int $distritoId, int $limit): array
    {
        $fqtn = $this->qualifiedTable('mobility', 'infracoes_transito');
        $bucketExpr = DB::getDriverName() === 'pgsql'
            ? "date_trunc('hour', ocorrido_em)"
            : "strftime('%Y-%m-%d %H:00:00', ocorrido_em)";

        $rows = DB::table($fqtn)
            ->selectRaw("{$bucketExpr} as ts, COUNT(*) as val")
            ->whereNotNull('ocorrido_em')
            ->when($distritoId !== null, fn ($q) => $q->where('distrito_id', $distritoId))
            ->groupByRaw($bucketExpr)
            ->orderByDesc('ts')
            ->limit($limit)
            ->get()
            ->all();

        if (! empty($rows) || $distritoId !== null) {
            return $rows;
        }

        $trafficTable = $this->qualifiedTable('mobility', 'registro_transitos');

        return DB::table($trafficTable)
            ->selectRaw('timestamp as ts, SUM(COALESCE(acidentes_ativos, 0)) as val')
            ->whereIn('origem_dado', ['real', 'misto'])
            ->groupBy('timestamp')
            ->orderByDesc('timestamp')
            ->limit($limit)
            ->get()
            ->all();
    }

    protected function qualifiedTable(string $schema, string $table): string
    {
        return DB::getDriverName() === 'pgsql' ? "{$schema}.{$table}" : $table;
    }

    protected function clampValue(float $value, float $min, float $max): float
    {
        return max($min, min($max, $value));
    }

    protected function computeErrorMetrics(array $actuals, array $absErrors, array $sqErrors): array
    {
        $n = count($absErrors);
        if ($n === 0) {
            return ['mae' => null, 'rmse' => null, 'accuracy_pct' => null];
        }

        $mae = array_sum($absErrors) / $n;
        $rmse = sqrt(array_sum($sqErrors) / $n);
        $meanAbsActual = array_sum(array_map('abs', $actuals)) / $n;
        $range = max($actuals) - min($actuals);
        $scale = max($meanAbsActual, $range, 1.0);
        $accuracy = max(0.0, min(100.0, (1.0 - ($mae / $scale)) * 100.0));

        return [
            'mae' => round($mae, 4),
            'rmse' => round($rmse, 4),
            'accuracy_pct' => round($accuracy, 2),
        ];
    }
}
