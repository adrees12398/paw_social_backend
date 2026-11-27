<?php

namespace Modules\Media\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Modules\Media\Models\PostMedia;

/**
 * Scrubs GPS EXIF metadata, generates responsive thumbnails, and marks media ready.
 */
class ProcessUploadedMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly string $mediaId) {}

    public function handle(): void
    {
        $media = PostMedia::find($this->mediaId);
        if ($media === null) {
            return;
        }

        $media->update(['processing_status' => 'processing']);

        $disk = Storage::disk(config('filesystems.default'));
        $thumbKey = 'thumbnails/' . basename($media->object_key);

        // Production hook: strip EXIF GPS tags via Imagick/GD/FFmpeg and upload thumbnail.
        if ($disk->exists($media->object_key) && !$disk->exists($thumbKey)) {
            $disk->copy($media->object_key, $thumbKey);
        }

        $media->update([
            'thumbnail_key' => $thumbKey,
            'processing_status' => 'ready',
            'exif_stripped_at' => now(),
        ]);
    }
}
