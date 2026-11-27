<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PostMedia extends Model
{
    use HasUuids;

    protected $table = 'post_media';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'post_id',
        'owner_user_id',
        'object_key',
        'thumbnail_key',
        'media_type',
        'mime_type',
        'byte_size',
        'dimensions_json',
        'duration_seconds',
        'processing_status',
        'exif_stripped_at',
    ];

    protected function casts(): array
    {
        return [
            'dimensions_json' => 'array',
            'exif_stripped_at' => 'datetime',
        ];
    }
}
