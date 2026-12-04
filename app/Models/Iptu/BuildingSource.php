<?php

namespace App\Models\Iptu;

use App\Models\Iptu\Concerns\UsesIptuSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BuildingSource extends Model
{
    use UsesIptuSchema;

    protected $table = 'building_sources';

    protected $guarded = [];

    protected $casts = [
        'area_m2' => 'float',
        'height_m' => 'float',
        'floors_count' => 'integer',
        'confidence' => 'float',
        'raw_attributes' => 'array',
        'imported_at' => 'datetime',
    ];

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function matches(): HasMany
    {
        return $this->hasMany(BuildingMatch::class);
    }
}
