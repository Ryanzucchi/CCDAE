<?php

namespace App\Models\Iptu;

use App\Models\Distrito;
use App\Models\Iptu\Concerns\UsesIptuSchema;
use App\Models\OsmBuilding;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Building extends Model
{
    use LogsActivity, UsesIptuSchema;

    protected $table = 'buildings';

    protected $guarded = [];

    protected $casts = [
        'footprint_area_m2' => 'float',
        'perimeter_m' => 'float',
        'estimated_height_m' => 'float',
        'floors_count' => 'integer',
        'confidence' => 'float',
        'has_3d_model' => 'boolean',
        'acquired_at' => 'datetime',
        'reference_date' => 'date',
        'attribute_origins' => 'array',
        'metadata' => 'array',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->useLogName('iptu_building');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class);
    }

    public function distrito(): BelongsTo
    {
        return $this->belongsTo(Distrito::class);
    }

    public function osmBuilding(): BelongsTo
    {
        return $this->belongsTo(OsmBuilding::class);
    }

    public function sources(): HasMany
    {
        return $this->hasMany(BuildingSource::class);
    }

    public function matches(): HasMany
    {
        return $this->hasMany(BuildingMatch::class);
    }

    public function model3d(): HasOne
    {
        return $this->hasOne(BuildingModel::class);
    }

    public function detections(): HasMany
    {
        return $this->hasMany(BuildingDetection::class);
    }

    public function validations(): HasMany
    {
        return $this->hasMany(BuildingValidation::class);
    }

    public function reconstructionJobs(): HasMany
    {
        return $this->hasMany(ReconstructionJob::class);
    }
}
