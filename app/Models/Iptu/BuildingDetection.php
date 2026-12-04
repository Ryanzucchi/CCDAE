<?php

namespace App\Models\Iptu;

use App\Models\Iptu\Concerns\UsesIptuSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BuildingDetection extends Model
{
    use UsesIptuSchema;

    protected $table = 'building_detections';

    protected $guarded = [];

    protected $casts = [
        'confidence' => 'float',
        'area_m2' => 'float',
        'is_missing_from_osm' => 'boolean',
        'attributes' => 'array',
    ];

    public function acquisition(): BelongsTo
    {
        return $this->belongsTo(ImageryAcquisition::class, 'imagery_acquisition_id');
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }
}
