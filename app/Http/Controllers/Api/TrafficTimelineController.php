<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Maps\MapCacheService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TrafficTimelineController extends Controller
{
    public function __invoke(Request $request, MapCacheService $cache): JsonResponse
    {
        $districtId = $request->integer('distrito_id') ?: null;
        $source = in_array($request->query('source'), ['real', 'simulado', 'chronos', 'comparativo'], true)
            ? (string) $request->query('source')
            : 'real';
        $cacheKey = 'mapa-transito:timeline:'.($districtId ?: 'todos').':'.$source;

        $payload = $cache->remember($cacheKey, 60, function () use ($districtId, $source): array {
            $summary = $this->buildSourceSummary($districtId);

            if ($source === 'chronos') {
                $timeline = $this->buildChronosTimeline($districtId, $summary);

                return ['timeline' => $timeline, 'summary' => $summary, 'source' => $source];
            }

            $originFilter = $source === 'simulado' ? ['simulado'] : ['real', 'misto'];
            $maxTs = DB::table('registro_transitos')
                ->whereIn('origem_dado', $originFilter)
                ->max('timestamp');

            if (! $maxTs) {
                return ['timeline' => [], 'summary' => $summary, 'source' => $source];
            }

            $since = Carbon::parse($maxTs)->subHours(24);
            $rows = DB::table('registro_transitos as registros')
                ->join('via_transitos as vias', 'vias.id', '=', 'registros.via_transito_id')
                ->whereIn('registros.origem_dado', $originFilter)
                ->where('registros.timestamp', '>=', $since)
                ->where('registros.timestamp', '<=', $maxTs)
                ->when($districtId, fn ($query) => $query->where('vias.distrito_id', $districtId))
                ->orderBy('registros.timestamp')
                ->get([
                    'registros.via_transito_id', 'registros.timestamp', 'registros.velocidade_media',
                    'registros.veiculos_total', 'registros.indice_congestionamento',
                    'registros.acidentes_ativos', 'registros.obras_ativas', 'registros.alagamento_ativo',
                    'registros.origem_dado', 'registros.fonte_dado', 'registros.confianca_dado',
                ]);

            $timeline = $rows->groupBy(fn ($row) => substr((string) $row->timestamp, 0, 13))
                ->take(-24)
                ->map(function ($hourRows): array {
                    $timestamp = Carbon::parse($hourRows->last()->timestamp);
                    $data = $hourRows->groupBy('via_transito_id')->map(function ($viaRows): array {
                        $record = $viaRows->last();
                        $speed = $record->velocidade_media !== null ? (float) $record->velocidade_media : null;
                        $index = $record->indice_congestionamento !== null ? (int) $record->indice_congestionamento : null;
                        $congestion = $index !== null
                            ? ($index >= 80 ? 'parado' : ($index >= 55 ? 'intenso' : ($index >= 30 ? 'moderado' : 'livre')))
                            : ($speed !== null ? ($speed < 10 ? 'parado' : ($speed < 20 ? 'intenso' : ($speed <= 40 ? 'moderado' : 'livre'))) : 'livre');

                        return [
                            (int) $record->via_transito_id,
                            $speed,
                            $record->veiculos_total !== null ? (int) $record->veiculos_total : null,
                            array_search($congestion, ['livre', 'moderado', 'intenso', 'parado'], true),
                            (int) ($record->acidentes_ativos ?? 0),
                            (int) ($record->obras_ativas ?? 0),
                            (bool) $record->alagamento_ativo,
                            $record->origem_dado ?? 'desconhecido', $record->fonte_dado, $record->confianca_dado,
                        ];
                    })->values()->all();

                    return [
                        'timestamp' => $timestamp->format('Y-m-d H:00'),
                        'label' => $timestamp->format('d/m H:00'),
                        'data' => $data,
                    ];
                })->values()->all();

            return ['timeline' => $timeline, 'summary' => $summary, 'source' => $source];
        });

        return response()->json($payload);
    }

    protected function buildSourceSummary(?int $districtId): array
    {
        $avgFor = function (array $origins) use ($districtId): array {
            $maxTs = DB::table('registro_transitos')->whereIn('origem_dado', $origins)->max('timestamp');
            if (! $maxTs) {
                return ['speed' => null, 'congestion' => null, 'at' => null];
            }
            $row = DB::table('registro_transitos as r')
                ->join('via_transitos as v', 'v.id', '=', 'r.via_transito_id')
                ->whereIn('r.origem_dado', $origins)
                ->where('r.timestamp', '>=', Carbon::parse($maxTs)->subMinutes(45))
                ->when($districtId, fn ($q) => $q->where('v.distrito_id', $districtId))
                ->selectRaw('AVG(r.velocidade_media) as avg_speed, AVG(r.indice_congestionamento) as avg_cong')
                ->first();

            return [
                'speed' => $row?->avg_speed !== null ? round((float) $row->avg_speed, 1) : null,
                'congestion' => $row?->avg_cong !== null ? round((float) $row->avg_cong, 1) : null,
                'at' => Carbon::parse($maxTs)->format('d/m H:i'),
            ];
        };

        $cSpeed = DB::table('chronos_forecasts')->where('serie', 'transito_velocidade')->where('is_backtest', false)->whereNull('scope_id')->orderBy('step_index')->orderByDesc('generated_at')->first();
        $cCong = DB::table('chronos_forecasts')->where('serie', 'transito_congestionamento')->where('is_backtest', false)->whereNull('scope_id')->orderBy('step_index')->orderByDesc('generated_at')->first();

        return [
            'real' => $avgFor(['real', 'misto']),
            'simulado' => $avgFor(['simulado']),
            'chronos' => [
                'speed' => $cSpeed?->predicted_value !== null ? round((float) $cSpeed->predicted_value, 1) : null,
                'congestion' => $cCong?->predicted_value !== null ? round((float) $cCong->predicted_value, 1) : null,
                'at' => $cSpeed?->target_timestamp ? Carbon::parse($cSpeed->target_timestamp)->format('d/m H:i') : null,
            ],
        ];
    }

    protected function buildChronosTimeline(?int $districtId, array $summary): array
    {
        $speedSteps = DB::table('chronos_forecasts')
            ->where('serie', 'transito_velocidade')
            ->where('is_backtest', false)
            ->whereNull('scope_id')
            ->orderBy('target_timestamp')
            ->limit(12)
            ->get();

        $congSteps = DB::table('chronos_forecasts')
            ->where('serie', 'transito_congestionamento')
            ->where('is_backtest', false)
            ->whereNull('scope_id')
            ->orderBy('target_timestamp')
            ->limit(12)
            ->get()
            ->keyBy(fn ($r) => (string) $r->target_timestamp);

        if ($speedSteps->isEmpty()) {
            return [];
        }

        $viaIds = DB::table('via_transitos')
            ->when($districtId, fn ($q) => $q->where('distrito_id', $districtId))
            ->limit(500)
            ->pluck('id');

        $timeline = [];
        foreach ($speedSteps as $step) {
            $ts = Carbon::parse($step->target_timestamp);
            $speed = round((float) $step->predicted_value, 1);
            $cRow = $congSteps->get((string) $step->target_timestamp);
            $index = $cRow ? (int) round((float) $cRow->predicted_value) : ($summary['real']['congestion'] ?? 15);
            $cong = $index >= 80 ? 'parado' : ($index >= 55 ? 'intenso' : ($index >= 30 ? 'moderado' : 'livre'));
            $congIdx = array_search($cong, ['livre', 'moderado', 'intenso', 'parado'], true);

            $data = [];
            foreach ($viaIds as $vid) {
                $data[] = [
                    (int) $vid,
                    $speed,
                    null,
                    $congIdx,
                    0,
                    0,
                    false,
                    'chronos',
                    'chronos-2-small',
                    null,
                ];
            }

            $timeline[] = [
                'timestamp' => $ts->format('Y-m-d H:i'),
                'label' => $ts->format('d/m H:i') . ' (Chronos)',
                'data' => $data,
            ];
        }

        return $timeline;
    }
}
