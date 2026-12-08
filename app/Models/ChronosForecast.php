<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChronosForecast extends Model
{
    protected $table = 'chronos_forecasts';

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
}
