<?php

namespace App\Models\Iptu;

use App\Models\Iptu\Concerns\UsesIptuSchema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImageryAsset extends Model
{
    use UsesIptuSchema;

    protected $table = 'imagery_assets';

    protected $guarded = [];

    protected $casts = [
        'file_size_bytes' => 'integer',
        'has_pyramids' => 'boolean',
        'metadata' => 'array',
    ];

    public function acquisition(): BelongsTo
    {
        return $this->belongsTo(ImageryAcquisition::class, 'imagery_acquisition_id');
    }
}
