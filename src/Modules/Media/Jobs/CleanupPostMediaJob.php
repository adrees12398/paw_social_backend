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
 * Deletes S3 objects and thumbnails when a post or media record is removed (PRD Section 4).
 */
class CleanupPostMediaJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly string $postId) {}

    public function handle(): void
    {
        $disk = Storage::disk(config('filesystems.default'));
        $items = PostMedia::where('post_id', $this->postId)->get();

        foreach ($items as $media) {
            if ($media->object_key && $disk->exists($media->object_key)) {
                $disk->delete($media->object_key);
            }
            if ($media->thumbnail_key && $disk->exists($media->thumbnail_key)) {
                $disk->delete($media->thumbnail_key);
            }
            $media->delete();
        }
    }
}
