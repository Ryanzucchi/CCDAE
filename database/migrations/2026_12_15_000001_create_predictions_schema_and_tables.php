<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SERIES_TABLES = [
        'temperatura' => 'chronos_2_small_temperatura',
        'chuva' => 'chronos_2_small_precipitacao',
        'vento' => 'chronos_2_small_vento',
        'pm25' => 'chronos_2_small_pm25',
        'transito_velocidade' => 'chronos_2_small_transito_velocidade',
        'transito_congestionamento' => 'chronos_2_small_transito_congestionamento',
        'infracoes_acidentes' => 'chronos_2_small_infracoes_acidentes',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE SCHEMA IF NOT EXISTS predictions');

        foreach (self::SERIES_TABLES as $serie => $table) {
            $fqtn = "predictions.{$table}";
            if (! Schema::hasTable($fqtn)) {
                Schema::create($fqtn, function (Blueprint $tableBlueprint) use ($table) {
                    $tableBlueprint->id();
                    $tableBlueprint->string('serie', 64);
                    $tableBlueprint->string('scope_type', 32)->default('global');
                    $tableBlueprint->unsignedBigInteger('scope_id')->nullable();
                    $tableBlueprint->string('modelo', 64)->default('chronos-2-small');
                    $tableBlueprint->unsignedInteger('intervalo_minutos')->default(20);
                    $tableBlueprint->unsignedInteger('context_points')->default(0);
                    $tableBlueprint->unsignedInteger('horizon_steps')->default(12);
                    $tableBlueprint->unsignedInteger('step_index')->default(1);
                    $tableBlueprint->timestamp('generated_at');
                    $tableBlueprint->timestamp('target_timestamp');
                    $tableBlueprint->double('predicted_value');
                    $tableBlueprint->double('quantile_10')->nullable();
                    $tableBlueprint->double('quantile_50')->nullable();
                    $tableBlueprint->double('quantile_90')->nullable();
                    $tableBlueprint->double('actual_value')->nullable();
                    $tableBlueprint->double('abs_error')->nullable();
                    $tableBlueprint->boolean('is_backtest')->default(false);
                    $tableBlueprint->json('metadata')->nullable();
                    $tableBlueprint->timestamps();

                    $tableBlueprint->index(['scope_type', 'scope_id', 'target_timestamp'], "{$table}_scope_target_idx");
                    $tableBlueprint->index(['is_backtest', 'generated_at'], "{$table}_bt_gen_idx");
                });
            }
        }

        $sourceTable = null;
        if (Schema::hasTable('geo.chronos_forecasts')) {
            $sourceTable = 'geo.chronos_forecasts';
        } elseif (Schema::hasTable('public.chronos_forecasts')) {
            $sourceTable = 'public.chronos_forecasts';
        }

        if ($sourceTable !== null) {
            foreach (self::SERIES_TABLES as $serie => $table) {
                $targetFqtn = "predictions.{$table}";
                DB::statement("
                    INSERT INTO {$targetFqtn} (
                        serie, scope_type, scope_id, modelo, intervalo_minutos,
                        context_points, horizon_steps, step_index, generated_at,
                        target_timestamp, predicted_value, quantile_10, quantile_50,
                        quantile_90, actual_value, abs_error, is_backtest, metadata,
                        created_at, updated_at
                    )
                    SELECT
                        serie, scope_type, scope_id, modelo, intervalo_minutos,
                        context_points, horizon_steps, step_index, generated_at,
                        target_timestamp, predicted_value, quantile_10, quantile_50,
                        quantile_90, actual_value, abs_error, is_backtest, metadata,
                        created_at, updated_at
                    FROM {$sourceTable}
                    WHERE serie = ?
                ", [$serie]);
            }

            DB::statement("DROP TABLE IF EXISTS {$sourceTable}");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::SERIES_TABLES as $table) {
            DB::statement("DROP TABLE IF EXISTS predictions.{$table}");
        }
        DB::statement('DROP SCHEMA IF EXISTS predictions');
    }
};
