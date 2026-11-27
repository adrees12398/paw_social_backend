<?php

namespace Modules\Posts\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Media\Jobs\CleanupPostMediaJob;
use Modules\Media\Models\PostMedia;
use Modules\Pets\Models\Pet;
use Modules\Posts\Models\Post;

class PostController
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'caption' => ['nullable', 'string', 'max:2200'],
            'visibility' => ['sometimes', 'in:public,followers_only,private'],
            'context_tag' => ['nullable', 'string', 'max:100'],
            'allow_cheers' => ['sometimes', 'boolean'],
            'pet_ids' => ['sometimes', 'array'],
            'pet_ids.*' => ['uuid'],
            'media_ids' => ['sometimes', 'array'],
            'media_ids.*' => ['uuid'],
            'hashtags' => ['sometimes', 'array'],
            'hashtags.*' => ['string', 'max:64'],
        ]);

        $userId = $request->user()->id;

        // Enforce ownership on every linked pet (PRD Section 4 Content rules).
        $petIds = $validated['pet_ids'] ?? [];
        if (!empty($petIds)) {
            $ownedCount = Pet::where('owner_user_id', $userId)
                ->whereIn('id', $petIds)
                ->count();
            if ($ownedCount !== count(array_unique($petIds))) {
                return response()->json([
                    'code' => 'forbidden',
                    'message' => 'You can only link pets owned by your account.',
                ], 403);
            }
        }

        $post = DB::transaction(function () use ($validated, $userId, $petIds) {
            $post = Post::create([
                'author_user_id' => $userId,
                'caption' => $validated['caption'] ?? null,
                'visibility' => $validated['visibility'] ?? 'public',
                'status' => 'published',
                'context_tag' => $validated['context_tag'] ?? null,
                'allow_cheers' => $validated['allow_cheers'] ?? true,
            ]);

            if (!empty($petIds)) {
                $post->pets()->sync($petIds);
            }

            if (!empty($validated['media_ids'])) {
                PostMedia::where('owner_user_id', $userId)
                    ->whereIn('id', $validated['media_ids'])
                    ->update(['post_id' => $post->id]);
            }

            foreach ($validated['hashtags'] ?? [] as $rawTag) {
                $normalized = preg_replace('/[^a-z0-9_]/', '', strtolower(ltrim(trim($rawTag), '#'))) ?? '';
                if ($normalized === '') {
                    continue;
                }
                $existing = DB::table('hashtags')->where('normalized_tag', $normalized)->first();
                $hashtagId = $existing?->id ?? (string) Str::uuid();
                if ($existing === null) {
                    DB::table('hashtags')->insert([
                        'id' => $hashtagId,
                        'normalized_tag' => $normalized,
                        'display_tag' => '#' . ltrim(trim($rawTag), '#'),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                DB::table('post_hashtags')->insertOrIgnore([
                    'post_id' => $post->id,
                    'hashtag_id' => $hashtagId,
                ]);
            }

            return $post;
        });

        return response()->json($post->load('pets', 'media'), 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $post = Post::with(['author:id,username,display_name', 'pets', 'media'])
            ->findOrFail($id);

        $viewerId = $request->user()?->id;

        if ($post->status !== 'published' && $post->author_user_id !== $viewerId) {
            return response()->json([
                'code' => 'not_found',
                'message' => 'Post not available.',
            ], 404);
        }

        if ($post->visibility === 'private' && $post->author_user_id !== $viewerId) {
            return response()->json([
                'code' => 'forbidden',
                'message' => 'This post is private.',
            ], 403);
        }

        return response()->json($post);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $post = Post::findOrFail($id);
        if ($post->author_user_id !== $request->user()->id) {
            return response()->json([
                'code' => 'forbidden',
                'message' => 'You can only delete your own posts.',
            ], 403);
        }

        $post->delete();
        CleanupPostMediaJob::dispatch($post->id);

        return response()->json(['status' => 'deleted']);
    }
}
