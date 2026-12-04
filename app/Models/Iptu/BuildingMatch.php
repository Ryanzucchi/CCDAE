<?php

namespace App\Models\Iptu;

use App\Models\Iptu\Concerns\UsesIptuSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BuildingMatch extends Model
{
    use UsesIptuSchema;

    protected $table = 'building_matches';

    protected $guarded = [];

    protected $casts = [
        'iou_score' => 'float',
        'distance_m' => 'float',
        'area_ratio' => 'float',
        'confidence' => 'float',
        'comparison_metrics' => 'array',
    ];

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(BuildingSource::class, 'building_source_id');
    }
}
