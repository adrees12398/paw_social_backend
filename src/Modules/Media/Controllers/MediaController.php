<?php

namespace Modules\Media\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Media\Jobs\ProcessUploadedMediaJob;
use Modules\Media\Models\PostMedia;

class MediaController
{
    public function createUploadSession(Request $request): JsonResponse
    {
        $maxBytes = (int) env('MEDIA_MAX_UPLOAD_BYTES', 15728640);
        $validated = $request->validate([
            'mime_type' => ['required', 'in:image/jpeg,image/png,image/webp'],
            'byte_size' => ['required', 'integer', 'min:1', "max:$maxBytes"],
            'dimensions' => ['sometimes', 'array'],
        ]);

        $ext = match ($validated['mime_type']) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };

        $mediaId = (string) Str::uuid();
        $objectKey = 'uploads/' . $request->user()->id . '/' . $mediaId . '.' . $ext;

        $media = PostMedia::create([
            'id' => $mediaId,
            'owner_user_id' => $request->user()->id,
            'object_key' => $objectKey,
            'media_type' => 'image',
            'mime_type' => $validated['mime_type'],
            'byte_size' => $validated['byte_size'],
            'dimensions_json' => $validated['dimensions'] ?? null,
            'processing_status' => 'pending',
        ]);

        return response()->json([
            'media_id' => $media->id,
            'object_key' => $media->object_key,
            'expires_in_seconds' => (int) env('MEDIA_SIGNED_URL_TTL_SECONDS', 300),
        ], 201);
    }

    public function completeUpload(Request $request, string $id): JsonResponse
    {
        $media = PostMedia::findOrFail($id);
        if ($media->owner_user_id !== $request->user()->id) {
            return response()->json([
                'code' => 'forbidden',
                'message' => 'You do not own this upload session.',
            ], 403);
        }

        ProcessUploadedMediaJob::dispatch($media->id);

        return response()->json([
            'media_id' => $media->id,
            'processing_status' => 'processing',
        ]);
    }

    public function status(Request $request, string $id): JsonResponse
    {
        $media = PostMedia::findOrFail($id);
        if ($media->owner_user_id !== $request->user()->id) {
            return response()->json([
                'code' => 'forbidden',
                'message' => 'You do not have access to this media status.',
            ], 403);
        }

        return response()->json([
            'media_id' => $media->id,
            'processing_status' => $media->processing_status,
            'exif_stripped' => $media->exif_stripped_at !== null,
        ]);
    }
}
