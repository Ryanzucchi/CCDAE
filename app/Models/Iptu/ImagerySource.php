<?php

namespace App\Models\Iptu;

use App\Models\Iptu\Concerns\UsesIptuSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImagerySource extends Model
{
    use UsesIptuSchema;

    protected $table = 'imagery_sources';

    protected $guarded = [];

    protected $casts = [
        'requires_auth' => 'boolean',
        'is_active' => 'boolean',
        'config' => 'array',
    ];

    public function acquisitions(): HasMany
    {
        return $this->hasMany(ImageryAcquisition::class);
    }
}
