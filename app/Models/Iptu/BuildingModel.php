<?php

namespace App\Models\Iptu;

use App\Models\Iptu\Concerns\UsesIptuSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class BuildingModel extends Model
{
    use LogsActivity, UsesIptuSchema;

    protected $table = 'building_models';

    protected $guarded = [];

    protected $casts = [
        'current_version' => 'integer',
        'generation_params' => 'array',
        'generated_at' => 'datetime',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->useLogName('iptu_building_model');
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(BuildingModelVersion::class);
    }
}
