<?php

namespace Modules\Media\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Media\Jobs\ProcessUploadedMediaJob;
use Modules\Media\Models\PostMedia;
use Modules\Posts\Models\Post;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class MediaController
{
    public function createUploadSession(Request $request): JsonResponse
    {
        $maxBytes = (int) config('media.max_upload_bytes', 25 * 1024 * 1024);
        $allowedMimes = config('media.allowed_mime_types', [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/heic',
            'video/mp4',
            'video/quicktime',
        ]);

        $validated = $request->validate([
            'mime_type' => ['required', 'string', Rule::in($allowedMimes)],
            'byte_size' => ['required', 'integer', 'min:1', "max:{$maxBytes}"],
            'dimensions' => ['nullable', 'array'],
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);

        $user = $request->user();
        $mediaId = (string) Str::uuid();
        $ext = explode('/', $validated['mime_type'])[1] ?? 'bin';
        $objectKey = "uploads/{$user->id}/{$mediaId}.{$ext}";
        $mediaType = str_starts_with($validated['mime_type'], 'video/') ? 'video' : 'image';

        $media = PostMedia::create([
            'id' => $mediaId,
            'owner_user_id' => $user->id,
            'object_key' => $objectKey,
            'media_type' => $mediaType,
            'mime_type' => $validated['mime_type'],
            'byte_size' => $validated['byte_size'],
            'dimensions_json' => $validated['dimensions'] ?? null,
            'duration_seconds' => $validated['duration_seconds'] ?? null,
            'processing_status' => 'pending',
        ]);

        $presignedUrl = null;
        if (config('filesystems.default') === 's3') {
            try {
                $presignedUrl = Storage::disk('s3')->temporaryUploadUrl(
                    $objectKey,
                    now()->addMinutes(15),
                    ['ContentType' => $validated['mime_type']],
                )['url'] ?? null;
            } catch (Throwable) {
                $presignedUrl = null;
            }
        }

        return response()->json([
            'media_id' => $media->id,
            'object_key' => $objectKey,
            'upload_url' => $presignedUrl,
            'media_url' => $media->media_url,
            'processing_status' => $media->processing_status,
            'expires_in_seconds' => 900,
        ], 201);
    }

    public function uploadDirect(Request $request): JsonResponse
    {
        $maxKb = (int) ceil((int) config('media.max_upload_bytes', 25 * 1024 * 1024) / 1024);
        $allowedMimes = config('media.allowed_mime_types', [
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/heic',
            'video/mp4',
            'video/quicktime',
        ]);

        $request->validate([
            'file' => ['required_without:image', 'file', "max:{$maxKb}"],
            'image' => ['required_without:file', 'file', "max:{$maxKb}"],
        ]);

        $uploaded = $request->file('file') ?? $request->file('image');
        $mimeType = (string) ($uploaded->getMimeType() ?: $uploaded->getClientMimeType() ?: 'image/jpeg');
        if (!in_array($mimeType, $allowedMimes, true) && !str_starts_with($mimeType, 'image/')) {
            return response()->json([
                'code' => 'validation_error',
                'message' => 'Unsupported media format.',
            ], 422);
        }

        $user = $request->user();
        $mediaId = (string) Str::uuid();
        $extension = $uploaded->getClientOriginalExtension() ?: (explode('/', $mimeType)[1] ?? 'jpg');
        $objectKey = "uploads/{$user->id}/{$mediaId}.{$extension}";
        $mediaType = str_starts_with($mimeType, 'video/') ? 'video' : 'image';

        $this->storeUploadedFile($objectKey, $uploaded->getContent());

        $media = PostMedia::create([
            'id' => $mediaId,
            'owner_user_id' => $user->id,
            'object_key' => $objectKey,
            'media_type' => $mediaType,
            'mime_type' => $mimeType,
            'byte_size' => (int) ($uploaded->getSize() ?: strlen($uploaded->getContent())),
            'processing_status' => 'ready',
            'exif_stripped_at' => now(),
        ]);

        return response()->json([
            'id' => $media->id,
            'media_id' => $media->id,
            'object_key' => $media->object_key,
            'media_url' => $media->media_url,
            'mime_type' => $media->mime_type,
            'byte_size' => (int) $media->byte_size,
            'processing_status' => $media->processing_status,
        ], 201);
    }

    public function serveFile(Request $request, string $id): Response
    {
        $media = PostMedia::findOrFail($id);

        if ($media->post_id !== null) {
            $post = Post::find($media->post_id);
            $viewer = $request->user();
            if ($post !== null && $post->visibility !== 'public' && $viewer?->id !== $post->author_user_id) {
                abort(403, 'You do not have permission to view this media.');
            }
        }

        foreach ($this->candidateDisks() as $diskName) {
            try {
                $disk = Storage::disk($diskName);
                if ($disk->exists($media->object_key)) {
                    $contents = $disk->get($media->object_key);

                    return response($contents, 200, [
                        'Content-Type' => $media->mime_type ?: 'application/octet-stream',
                        'Cache-Control' => 'public, max-age=86400',
                    ]);
                }
            } catch (Throwable) {
                continue;
            }
        }

        abort(404, 'Media file not found.');
    }

    public function complete(Request $request, string $id): JsonResponse
    {
        $media = PostMedia::findOrFail($id);
        abort_unless($media->owner_user_id === $request->user()->id, 403, 'Not authorized for this media item.');

        ProcessUploadedMediaJob::dispatch($media->id);

        return response()->json([
            'id' => $media->id,
            'media_id' => $media->id,
            'media_url' => $media->media_url,
            'processing_status' => 'processing',
        ], 202);
    }

    public function status(Request $request, string $id): JsonResponse
    {
        $media = PostMedia::findOrFail($id);
        abort_unless($media->owner_user_id === $request->user()->id, 403, 'Not authorized for this media item.');

        return response()->json([
            'id' => $media->id,
            'media_id' => $media->id,
            'media_url' => $media->media_url,
            'processing_status' => $media->processing_status,
            'thumbnail_key' => $media->thumbnail_key,
            'exif_stripped_at' => $media->exif_stripped_at?->toIso8601String(),
        ]);
    }

    private function storeUploadedFile(string $objectKey, string $bytes): void
    {
        $defaultDisk = config('filesystems.default', 'local');
        try {
            Storage::disk($defaultDisk)->put($objectKey, $bytes);

            return;
        } catch (Throwable) {
            if ($defaultDisk !== 'local') {
                Storage::disk('local')->put($objectKey, $bytes);

                return;
            }
            throw new \RuntimeException('Failed to store uploaded media file.');
        }
    }

    private function candidateDisks(): array
    {
        return array_values(array_unique([config('filesystems.default', 'local'), 'local', 's3']));
    }
}
