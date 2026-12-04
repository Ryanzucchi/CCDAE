<?php

namespace App\Models\Iptu;

use App\Models\Iptu\Concerns\UsesIptuSchema;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class BuildingValidation extends Model
{
    use LogsActivity, UsesIptuSchema;

    protected $table = 'building_validations';

    protected $guarded = [];

    protected $casts = [
        'changes' => 'array',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logAll()->useLogName('iptu_validation');
    }

    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
