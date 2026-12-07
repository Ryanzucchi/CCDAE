<?php

namespace App\Models\Iptu;

use App\Models\Distrito;
use App\Models\Iptu\Concerns\UsesIptuSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Property extends Model
{
    use LogsActivity, UsesIptuSchema;

    protected $table = 'properties';

    protected $guarded = [];

    protected $casts = [
        'parcel_area_m2' => 'float',
        'confidence' => 'float',
        'reference_date' => 'date',
        'metadata' => 'array',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->useLogName('iptu_property');
    }

    public function distrito(): BelongsTo
    {
        return $this->belongsTo(Distrito::class);
    }

    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class);
    }

    public function buildings(): HasMany
    {
        return $this->hasMany(Building::class);
    }
}
