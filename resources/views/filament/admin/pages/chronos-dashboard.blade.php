@php
    $data = $this->getDashboardData();
    $health = $data['health'];
    $accuracy = $data['accuracy'];
    $globalAccuracy = $data['globalAccuracy'];
    $chartPayload = $data['chartPayload'];
@endphp

<x-filament-panels::page>
    <style>
        .chronos-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); }
        @media (min-width: 1024px) { .chronos-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        .chronos-card { background: #ffffff; border: 1px solid rgba(148, 163, 184, 0.3); border-radius: 0.75rem; padding: 1rem 1.25rem; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06); }
        .dark .chronos-card { background: rgba(15, 23, 42, 0.75); border-color: rgba(148, 163, 184, 0.2); box-shadow: none; }
        .chronos-kpi-title { font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; color: #64748b; margin-bottom: 0.35rem; }
        .dark .chronos-kpi-title { color: #94a3b8; }
        .chronos-kpi-value { font-size: 1.55rem; font-weight: 700; color: #0f172a; line-height: 1.2; }
        .dark .chronos-kpi-value { color: #f8fafc; }
        .chronos-kpi-sub { font-size: 0.8rem; color: #475569; margin-top: 0.3rem; }
        .dark .chronos-kpi-sub { color: #cbd5e1; }
        .chronos-toolbar { display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: end; justify-content: space-between; }
        .chronos-controls { display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: end; }
        .chronos-field { display: flex; flex-direction: column; gap: 0.3rem; min-width: 190px; }
        .chronos-field label { font-size: 0.75rem; font-weight: 600; color: #334155; }
        .dark .chronos-field label { color: #cbd5e1; }
        .chronos-select { background: #ffffff; color: #0f172a; border: 1px solid rgba(148, 163, 184, 0.45); border-radius: 0.5rem; padding: 0.5rem 0.75rem; font-size: 0.875rem; }
        .dark .chronos-select { background: #0f172a; color: #f8fafc; border-color: rgba(148, 163, 184, 0.3); }
        .chronos-mode-group { display: inline-flex; border-radius: 0.5rem; overflow: hidden; border: 1px solid rgba(99, 102, 241, 0.45); }
        .chronos-mode-btn { padding: 0.45rem 0.9rem; font-size: 0.82rem; font-weight: 600; background: #f8fafc; color: #334155; border: none; cursor: pointer; transition: all .15s; }
        .dark .chronos-mode-btn { background: #0f172a; color: #cbd5e1; }
        .chronos-mode-btn.active { background: #4f46e5; color: #ffffff; }
        .chronos-table-wrap { overflow-x: auto; }
        .chronos-table { width: 100%; border-collapse: collapse; font-size: 0.84rem; color: #0f172a; }
        .dark .chronos-table { color: #e2e8f0; }
        .chronos-table th, .chronos-table td { padding: 0.55rem 0.75rem; border-bottom: 1px solid rgba(148, 163, 184, 0.2); text-align: left; }
        .chronos-table th { color: #64748b; font-weight: 600; font-size: 0.76rem; text-transform: uppercase; }
        .dark .chronos-table th { color: #94a3b8; }
        .chronos-badge { display: inline-block; padding: 0.15rem 0.5rem; border-radius: 9999px; font-size: 0.72rem; font-weight: 600; }
        .chronos-badge-ok { background: rgba(16, 185, 129, 0.16); color: #047857; }
        .dark .chronos-badge-ok { background: rgba(16, 185, 129, 0.2); color: #34d399; }
        .chronos-badge-warn { background: rgba(245, 158, 11, 0.18); color: #b45309; }
        .dark .chronos-badge-warn { background: rgba(245, 158, 11, 0.2); color: #fbbf24; }
        .chronos-badge-indigo { background: rgba(99, 102, 241, 0.16); color: #4338ca; }
        .dark .chronos-badge-indigo { background: rgba(99, 102, 241, 0.2); color: #a5b4fc; }
        .chronos-chart-box { position: relative; height: 380px; width: 100%; }
    </style>

    {{-- KPIs principais --}}
    <div class="chronos-grid">
        <div class="chronos-card">
            <div class="chronos-kpi-title">Motor Chronos</div>
            <div class="chronos-kpi-value">
                {{ $health['reachable'] ? 'ONLINE' : 'OFFLINE' }}
            </div>
            <div class="chronos-kpi-sub">
                Modelo: <strong>{{ $health['model'] ?? 'chronos-2-small' }}</strong>
                @if($health['busy'] ?? false)
                    <span class="chronos-badge chronos-badge-warn">Em inferência</span>
                @else
                    <span class="chronos-badge chronos-badge-ok">Pronto</span>
                @endif
            </div>
        </div>

        <div class="chronos-card">
            <div class="chronos-kpi-title">Dados Reais ({{ $data['meta']['unit'] }})</div>
            <div class="chronos-kpi-value">
                {{ $data['latestReal'] ? number_format($data['latestReal']['value'], 2, ',', '.') : '—' }}
            </div>
            <div class="chronos-kpi-sub">
                {{ $data['realCount'] }} pontos reais · Fallback simulado:
                <span class="chronos-badge {{ $data['allowSimulatedFallback'] ? 'chronos-badge-warn' : 'chronos-badge-ok' }}">
                    {{ $data['allowSimulatedFallback'] ? 'Permitido' : 'Bloqueado (100% Real)' }}
                </span>
            </div>
        </div>

        <div class="chronos-card">
            <div class="chronos-kpi-title">Acurácia da Série</div>
            <div class="chronos-kpi-value">
                {{ $accuracy['accuracy_pct'] !== null ? number_format($accuracy['accuracy_pct'], 1, ',', '.') . '%' : '—' }}
            </div>
            <div class="chronos-kpi-sub">
                MAE: {{ $accuracy['mae'] ?? '—' }} · RMSE: {{ $accuracy['rmse'] ?? '—' }} ({{ $accuracy['evaluated'] }} avaliados)
            </div>
        </div>

        <div class="chronos-card">
            <div class="chronos-kpi-title">Acurácia Global Chronos</div>
            <div class="chronos-kpi-value">
                {{ $globalAccuracy['accuracy_pct'] !== null ? number_format($globalAccuracy['accuracy_pct'], 1, ',', '.') . '%' : '—' }}
            </div>
            <div class="chronos-kpi-sub">
                Cobertura P10–P90: {{ $globalAccuracy['coverage_p10_p90_pct'] !== null ? $globalAccuracy['coverage_p10_p90_pct'] . '%' : '—' }} · {{ $globalAccuracy['evaluated'] }} pontos
            </div>
        </div>
    </div>

    {{-- Controles e Switch de Visão --}}
    <x-filament::section>
        <div class="chronos-toolbar">
            <div class="chronos-controls">
                <div class="chronos-field">
                    <label>Série Temporal</label>
                    <select wire:model.live="selectedSerie" class="chronos-select">
                        @foreach($data['seriesOptions'] as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                @if($data['supportsDistrito'])
                    <div class="chronos-field">
                        <label>Escopo / Distrito</label>
                        <select wire:model.live="selectedDistrito" class="chronos-select">
                            <option value="">Todos os distritos (Média Global)</option>
                            @foreach($data['distritos'] as $id => $nome)
                                <option value="{{ $id }}">{{ $nome }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="chronos-field" style="min-width: 130px;">
                    <label>Horizonte (Passos)</label>
                    <select wire:model.live="horizonSteps" class="chronos-select">
                        <option value="6">6 passos</option>
                        <option value="12">12 passos</option>
                        <option value="24">24 passos</option>
                        <option value="36">36 passos</option>
                        <option value="48">48 passos</option>
                    </select>
                </div>

                <div class="chronos-field" style="min-width: auto;">
                    <label>Modo de Visualização</label>
                    <div class="chronos-mode-group">
                        <button type="button" wire:click="setViewMode('real')" class="chronos-mode-btn {{ $viewMode === 'real' ? 'active' : '' }}">
                            Dados Reais
                        </button>
                        <button type="button" wire:click="setViewMode('chronos')" class="chronos-mode-btn {{ $viewMode === 'chronos' ? 'active' : '' }}">
                            Visão Chronos
                        </button>
                        <button type="button" wire:click="setViewMode('comparativo')" class="chronos-mode-btn {{ $viewMode === 'comparativo' ? 'active' : '' }}">
                            Comparativo Real vs Chronos
                        </button>
                    </div>
                </div>
            </div>

            <div style="display: flex; flex-wrap: wrap; gap: 0.5rem;">
                <x-filament::button wire:click="runForecastNow" color="primary" icon="heroicon-o-sparkles">
                    Prever Agora (Chronos)
                </x-filament::button>
                <x-filament::button wire:click="runBacktestNow" color="info" icon="heroicon-o-chart-bar">
                    Medir Acurácia (Backtest)
                </x-filament::button>
                <x-filament::button wire:click="runAllSeriesNow" color="gray" icon="heroicon-o-bolt">
                    Rodar Todas as Séries
                </x-filament::button>
                <x-filament::button wire:click="collectRealDataNow" color="success" icon="heroicon-o-arrow-path">
                    Coletar Reais Agora
                </x-filament::button>
            </div>
        </div>
    </x-filament::section>

    {{-- Gráfico Temporal --}}
    <x-filament::section heading="Série Temporal: {{ $data['meta']['label'] }}">
        <div class="chronos-chart-box" wire:ignore>
            <canvas id="chronos-main-chart"></canvas>
        </div>
    </x-filament::section>

    {{-- Resumo por Série --}}
    <x-filament::section heading="Desempenho do Chronos por Série Temporal (100% Dados Reais)">
        <div class="chronos-table-wrap">
            <table class="chronos-table">
                <thead>
                    <tr>
                        <th>Série</th>
                        <th>Cadência</th>
                        <th>Acurácia</th>
                        <th>MAE</th>
                        <th>RMSE</th>
                        <th>Cobertura P10–P90</th>
                        <th>Avaliados</th>
                        <th>Última Previsão Futura</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($data['seriesSummary'] as $row)
                        <tr>
                            <td><strong>{{ $row['label'] }}</strong></td>
                            <td>{{ $row['interval'] }} min</td>
                            <td>
                                @if($row['accuracy_pct'] !== null)
                                    <span class="chronos-badge {{ $row['accuracy_pct'] >= 85 ? 'chronos-badge-ok' : 'chronos-badge-warn' }}">
                                        {{ number_format($row['accuracy_pct'], 1, ',', '.') }}%
                                    </span>
                                @else
                                    —
                                @endif
                            </td>
                            <td>{{ $row['mae'] !== null ? number_format($row['mae'], 3, ',', '.') : '—' }}</td>
                            <td>{{ $row['rmse'] !== null ? number_format($row['rmse'], 3, ',', '.') : '—' }}</td>
                            <td>{{ $row['coverage'] !== null ? $row['coverage'] . '%' : '—' }}</td>
                            <td>{{ $row['evaluated'] }}</td>
                            <td>
                                @if($row['next_pred'] !== null)
                                    {{ number_format($row['next_pred'], 2, ',', '.') }} {{ $row['unit'] }}
                                    <span style="color:#94a3b8;">({{ $row['next_at'] }})</span>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>

    {{-- Últimos Pontos Previstos vs Reais --}}
    <x-filament::section heading="Últimos Passos Gerados pelo Chronos">
        <div class="chronos-table-wrap">
            <table class="chronos-table">
                <thead>
                    <tr>
                        <th>Alvo</th>
                        <th>Tipo</th>
                        <th>Previsto (Chronos)</th>
                        <th>Faixa P10 – P90</th>
                        <th>Real Coletado</th>
                        <th>Erro Absoluto</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($data['forecasts'] as $fc)
                        <tr>
                            <td>{{ $fc->target_timestamp->format('d/m/Y H:i') }}</td>
                            <td>
                                <span class="chronos-badge {{ $fc->is_backtest ? 'chronos-badge-warn' : 'chronos-badge-indigo' }}">
                                    {{ $fc->is_backtest ? 'Backtest' : 'Previsão' }}
                                </span>
                            </td>
                            <td><strong>{{ number_format($fc->predicted_value, 2, ',', '.') }}</strong> {{ $data['meta']['unit'] }}</td>
                            <td>
                                {{ $fc->quantile_10 !== null ? number_format($fc->quantile_10, 2, ',', '.') : '—' }}
                                –
                                {{ $fc->quantile_90 !== null ? number_format($fc->quantile_90, 2, ',', '.') : '—' }}
                            </td>
                            <td>
                                {{ $fc->actual_value !== null ? number_format($fc->actual_value, 2, ',', '.') . ' ' . $data['meta']['unit'] : 'Aguardando coleta' }}
                            </td>
                            <td>
                                {{ $fc->abs_error !== null ? number_format($fc->abs_error, 3, ',', '.') : '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="color: #94a3b8;">
                                Nenhuma previsão gerada ainda para esta série. Clique em <strong>Prever Agora (Chronos)</strong>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
    <script>
        (function () {
            let chronosChartInstance = null;
            const initialPayload = @json($chartPayload);

            function renderChronosChart(payload) {
                const canvas = document.getElementById('chronos-main-chart');
                if (!canvas || typeof Chart === 'undefined') return;

                if (chronosChartInstance) {
                    chronosChartInstance.destroy();
                }

                const datasets = [];
                const showReal = payload.viewMode === 'real' || payload.viewMode === 'comparativo';
                const showChronos = payload.viewMode === 'chronos' || payload.viewMode === 'comparativo';

                if (showChronos && payload.showBand) {
                    datasets.push({
                        label: 'Chronos P10',
                        data: payload.q10,
                        borderColor: 'rgba(99, 102, 241, 0.25)',
                        backgroundColor: 'rgba(99, 102, 241, 0.08)',
                        borderWidth: 1,
                        pointRadius: 0,
                        spanGaps: true,
                        fill: false,
                    });
                    datasets.push({
                        label: 'Chronos P90',
                        data: payload.q90,
                        borderColor: 'rgba(99, 102, 241, 0.25)',
                        backgroundColor: 'rgba(99, 102, 241, 0.14)',
                        borderWidth: 1,
                        pointRadius: 0,
                        spanGaps: true,
                        fill: '-1',
                    });
                }

                if (showReal) {
                    datasets.push({
                        label: 'Dados Reais (' + payload.unit + ')',
                        data: payload.real,
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.15)',
                        borderWidth: 2.5,
                        tension: 0.25,
                        pointRadius: 2.5,
                        spanGaps: true,
                    });
                }

                if (showChronos) {
                    datasets.push({
                        label: 'Previsão Chronos (' + payload.unit + ')',
                        data: payload.chronos,
                        borderColor: '#818cf8',
                        backgroundColor: 'rgba(129, 140, 248, 0.2)',
                        borderDash: [6, 4],
                        borderWidth: 2.5,
                        tension: 0.25,
                        pointRadius: 3,
                        spanGaps: true,
                    });
                }

                const isDark = document.documentElement.classList.contains('dark');
                const tickColor = isDark ? '#94a3b8' : '#475569';
                const legendColor = isDark ? '#cbd5e1' : '#334155';
                const gridColor = isDark ? 'rgba(148,163,184,0.12)' : 'rgba(148,163,184,0.22)';

                chronosChartInstance = new Chart(canvas.getContext('2d'), {
                    type: 'line',
                    data: {
                        labels: payload.labels,
                        datasets: datasets,
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { labels: { color: legendColor } },
                        },
                        scales: {
                            x: { ticks: { color: tickColor, maxRotation: 45 }, grid: { color: gridColor } },
                            y: { ticks: { color: tickColor }, grid: { color: gridColor } },
                        },
                    },
                });
            }

            document.addEventListener('DOMContentLoaded', function () {
                renderChronosChart(initialPayload);
            });

            document.addEventListener('livewire:initialized', function () {
                renderChronosChart(initialPayload);
                Livewire.on('chronos-chart-updated', function (event) {
                    if (event && event.payload) {
                        renderChronosChart(event.payload);
                    }
                });
            });
        })();
    </script>
</x-filament-panels::page>
