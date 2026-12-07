<?php

namespace Modules\Media\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PostMedia extends Model
{
    use HasUuids;

    protected $table = 'post_media';
    protected $keyType = 'string';
    public $incrementing = false;
    protected $appends = ['media_url'];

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

    public function getMediaUrlAttribute(): string
    {
        if (str_starts_with((string) $this->object_key, 'http://')
            || str_starts_with((string) $this->object_key, 'https://')) {
            return (string) $this->object_key;
        }

        $diskName = config('filesystems.default', 'local');
        if ($diskName === 's3') {
            try {
                return Storage::disk('s3')->temporaryUrl($this->object_key, now()->addMinutes(60));
            } catch (Throwable) {
                // Fall back to the API file streaming endpoint when S3 signed URLs are unavailable.
            }
        }

        return url("/api/v1/media/{$this->id}/file");
    }
}
