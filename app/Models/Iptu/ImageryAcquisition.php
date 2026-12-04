<?php

namespace App\Models\Iptu;

use App\Models\Iptu\Concerns\UsesIptuSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImageryAcquisition extends Model
{
    use UsesIptuSchema;

    protected $table = 'imagery_acquisitions';

    protected $guarded = [];

    protected $casts = [
        'captured_at' => 'datetime',
        'spatial_resolution_m' => 'float',
        'cloud_cover_pct' => 'float',
        'bbox' => 'array',
        'metadata' => 'array',
    ];

    public function source(): BelongsTo
    {
        return $this->belongsTo(ImagerySource::class, 'imagery_source_id');
    }

    public function assets(): HasMany
    {
        return $this->hasMany(ImageryAsset::class);
    }

    public function detections(): HasMany
    {
        return $this->hasMany(BuildingDetection::class);
    }
}
