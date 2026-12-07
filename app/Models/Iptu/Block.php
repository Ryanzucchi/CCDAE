<?php

namespace App\Models\Iptu;

use App\Models\Distrito;
use App\Models\Iptu\Concerns\UsesIptuSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Block extends Model
{
    use LogsActivity, UsesIptuSchema;

    protected $table = 'blocks';

    protected $guarded = [];

    protected $casts = [
        'area_m2' => 'float',
        'perimeter_m' => 'float',
        'buildings_count' => 'integer',
        'built_area_m2' => 'float',
        'streets' => 'array',
        'eii_sources_used' => 'array',
        'eii_resolution_m' => 'float',
        'eii_generated_at' => 'datetime',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->useLogName('iptu_block');
    }

    public function distrito(): BelongsTo
    {
        return $this->belongsTo(Distrito::class);
    }

    public function buildings(): HasMany
    {
        return $this->hasMany(Building::class);
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }
}
