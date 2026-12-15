<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ChronosForecast extends Model
{
    public const SERIES_TABLES = [
        'temperatura' => 'chronos_2_small_temperatura',
        'chuva' => 'chronos_2_small_precipitacao',
        'vento' => 'chronos_2_small_vento',
        'pm25' => 'chronos_2_small_pm25',
        'transito_velocidade' => 'chronos_2_small_transito_velocidade',
        'transito_congestionamento' => 'chronos_2_small_transito_congestionamento',
        'infracoes_acidentes' => 'chronos_2_small_infracoes_acidentes',
    ];

    protected $table = 'predictions.chronos_2_small_temperatura';

    protected $fillable = [
        'serie',
        'scope_type',
        'scope_id',
        'modelo',
        'intervalo_minutos',
        'context_points',
        'horizon_steps',
        'step_index',
        'generated_at',
        'target_timestamp',
        'predicted_value',
        'quantile_10',
        'quantile_50',
        'quantile_90',
        'actual_value',
        'abs_error',
        'is_backtest',
        'metadata',
    ];

    protected $casts = [
        'generated_at' => 'datetime',
        'target_timestamp' => 'datetime',
        'predicted_value' => 'float',
        'quantile_10' => 'float',
        'quantile_50' => 'float',
        'quantile_90' => 'float',
        'actual_value' => 'float',
        'abs_error' => 'float',
        'is_backtest' => 'boolean',
        'metadata' => 'array',
    ];

    public static function tableForSerie(string $serie): string
    {
        if (! isset(self::SERIES_TABLES[$serie])) {
            throw new InvalidArgumentException("Série Chronos desconhecida: {$serie}");
        }

        return self::SERIES_TABLES[$serie];
    }

    public static function qualifiedTableForSerie(string $serie): string
    {
        $table = self::tableForSerie($serie);

        return DB::getDriverName() === 'pgsql' ? "predictions.{$table}" : $table;
    }

    public static function forSerie(string $serie): Builder
    {
        $instance = new static;
        $instance->setTable(self::qualifiedTableForSerie($serie));

        return $instance->newQuery();
    }
}
