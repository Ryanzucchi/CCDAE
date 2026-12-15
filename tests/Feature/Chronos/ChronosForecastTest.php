<?php

namespace Tests\Feature\Chronos;

use App\Jobs\CollectTrafficData;
use App\Models\ChronosForecast;
use App\Services\Chronos\ChronosForecastService;
use App\Services\Traffic\TomTomTrafficProvider;
use App\Services\Traffic\TomTomVectorTrafficCollector;
use App\Services\Traffic\TrafficSimulationService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ChronosForecastTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'services.chronos.url' => 'http://chronos.test:8000',
            'services.chronos.allow_simulated_fallback' => false,
        ]);
        DB::purge('sqlite');

        Schema::create('chronos_2_small_temperatura', function (Blueprint $table) {
            $table->id();
            $table->string('serie', 64);
            $table->string('scope_type', 32)->default('global');
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->string('modelo', 64)->default('chronos-2-small');
            $table->unsignedInteger('intervalo_minutos')->default(20);
            $table->unsignedInteger('context_points')->default(0);
            $table->unsignedInteger('horizon_steps')->default(12);
            $table->unsignedInteger('step_index')->default(1);
            $table->timestamp('generated_at');
            $table->timestamp('target_timestamp');
            $table->double('predicted_value');
            $table->double('quantile_10')->nullable();
            $table->double('quantile_50')->nullable();
            $table->double('quantile_90')->nullable();
            $table->double('actual_value')->nullable();
            $table->double('abs_error')->nullable();
            $table->boolean('is_backtest')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('temperatura_registrada', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('distrito_id')->default(1);
            $table->timestamp('timestamp');
            $table->double('temperatura');
            $table->double('sensacao_termica')->nullable();
            $table->string('origem_dado', 32);
            $table->string('fonte_dado', 64)->nullable();
        });

        Schema::create('activity_log', function (Blueprint $table) {
            $table->id();
            $table->string('log_name')->nullable();
            $table->text('description')->nullable();
            $table->nullableMorphs('subject');
            $table->nullableMorphs('causer');
            $table->json('properties')->nullable();
            $table->string('event')->nullable();
            $table->uuid('batch_uuid')->nullable();
            $table->timestamps();
        });

        Schema::create('via_transitos', function (Blueprint $table) {
            $table->id();
            $table->string('nome')->nullable();
        });

        Schema::create('registro_transitos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('via_transito_id');
            $table->timestamp('timestamp');
            $table->double('velocidade_media')->nullable();
            $table->double('indice_congestionamento')->nullable();
            $table->integer('acidentes_ativos')->default(0);
            $table->string('origem_dado', 32)->default('real');
        });
    }

    public function test_chronos_ignores_simulated_rows_and_persists_forecast_and_backtest(): void
    {
        $base = Carbon::parse('2026-12-08 08:00:00');
        for ($i = 0; $i < 10; $i++) {
            DB::table('temperatura_registrada')->insert([
                'distrito_id' => 1,
                'timestamp' => $base->copy()->addMinutes($i * 20),
                'temperatura' => 26.0 + ($i * 0.2),
                'origem_dado' => 'real',
                'fonte_dado' => 'Open-Meteo',
            ]);
        }

        // Insere dado simulado extremo que NÃO pode contaminar o contexto do Chronos.
        DB::table('temperatura_registrada')->insert([
            'distrito_id' => 1,
            'timestamp' => $base->copy()->addMinutes(200),
            'temperatura' => 99.0,
            'origem_dado' => 'simulado',
            'fonte_dado' => 'fallback_ccdae',
        ]);

        Http::fake([
            'http://chronos.test:8000/health' => Http::response([
                'status' => 'ok',
                'busy' => false,
                'model' => 'chronos-2-small',
            ], 200),
            'http://chronos.test:8000/forecast' => Http::response([
                'predictions' => [27.5, 27.7, 27.9],
                'quantile_levels' => [0.1, 0.5, 0.9],
                'quantiles' => [
                    [26.5, 27.5, 28.5],
                    [26.7, 27.7, 28.7],
                    [26.9, 27.9, 28.9],
                ],
            ], 200),
        ]);

        $service = app(ChronosForecastService::class);
        $points = $service->loadRealSeries('temperatura', null, 50);

        $this->assertCount(10, $points);
        $this->assertEquals(27.8, $points[9]['value']);

        $forecast = $service->forecastSeries('temperatura', null, 3);
        $this->assertSame('ok', $forecast['status']);
        $this->assertSame(3, $forecast['created']);
        $this->assertSame(3, ChronosForecast::forSerie('temperatura')->where('is_backtest', false)->count());

        $backtest = $service->backtestSeries('temperatura', null, 3);
        $this->assertSame('ok', $backtest['status']);
        $this->assertSame(3, $backtest['evaluated']);
        $this->assertGreaterThan(95.0, $backtest['accuracy_pct']);
    }

    public function test_collect_traffic_data_does_not_write_simulated_fallback_when_disabled(): void
    {
        $provider = $this->createMock(TomTomTrafficProvider::class);
        $provider->method('available')->willReturn(false);

        $collector = $this->createMock(TomTomVectorTrafficCollector::class);
        $sim = $this->createMock(TrafficSimulationService::class);
        $sim->expects($this->never())->method('simulateViaSnapshot');

        (new CollectTrafficData)->handle($provider, $collector, $sim);

        $this->assertSame(0, DB::table('registro_transitos')->count());
    }
}
