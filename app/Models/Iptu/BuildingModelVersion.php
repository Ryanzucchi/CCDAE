<?php

namespace App\Models\Iptu;

use App\Models\Iptu\Concerns\UsesIptuSchema;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BuildingModelVersion extends Model
{
    use UsesIptuSchema;

    protected $table = 'building_model_versions';

    protected $guarded = [];

    protected $casts = [
        'version' => 'integer',
        'file_size_bytes' => 'integer',
        'polygon_count' => 'integer',
        'params_snapshot' => 'array',
    ];

    public function buildingModel(): BelongsTo
    {
        return $this->belongsTo(BuildingModel::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
