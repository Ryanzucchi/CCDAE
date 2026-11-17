<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Poste extends Model
{
    use LogsActivity;

    protected $table = 'infrastructure.postes';

    protected $guarded = [];

    protected $casts = [
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
        'data_instalacao' => 'date',
        'ultima_manutencao' => 'date',
        'possui_iluminacao' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll();
    }

    public function distrito()
    {
        return $this->belongsTo(Distrito::class);
    }

    public function equipamentos()
    {
        return $this->hasMany(EquipamentoInfraestrutura::class);
    }
}
