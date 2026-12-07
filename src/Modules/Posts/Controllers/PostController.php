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
use Modules\Posts\Support\PostFormatter;

class PostController
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'caption' => ['nullable', 'string', 'max:2000'],
            'visibility' => ['sometimes', 'in:public,followers_only,private'],
            'context_tag' => ['nullable', 'string', 'max:100'],
            'allow_cheers' => ['sometimes', 'boolean'],
            'pet_ids' => ['nullable', 'array', 'max:5'],
            'pet_ids.*' => ['uuid'],
            'media_ids' => ['nullable', 'array', 'max:10'],
            'media_ids.*' => ['uuid'],
            'hashtags' => ['nullable', 'array', 'max:15'],
            'hashtags.*' => ['string', 'max:60'],
        ]);

        $user = $request->user();
        $petIds = $validated['pet_ids'] ?? [];

        if (!empty($petIds)) {
            $ownedCount = Pet::whereIn('id', $petIds)
                ->where('owner_user_id', $user->id)
                ->count();
            abort_unless($ownedCount === count($petIds), 403, 'You can only link your own pet profiles.');
        }

        $post = DB::transaction(function () use ($validated, $user, $petIds) {
            $post = Post::create([
                'author_user_id' => $user->id,
                'caption' => $validated['caption'] ?? null,
                'visibility' => $validated['visibility'] ?? 'public',
                'status' => 'published',
                'context_tag' => $validated['context_tag'] ?? null,
                'allow_cheers' => $validated['allow_cheers'] ?? true,
                'shares_count' => 0,
            ]);

            if (!empty($petIds)) {
                $post->pets()->sync($petIds);
            }

            if (!empty($validated['media_ids'])) {
                PostMedia::whereIn('id', $validated['media_ids'])
                    ->where('owner_user_id', $user->id)
                    ->update(['post_id' => $post->id]);
            }

            foreach ($validated['hashtags'] ?? [] as $rawTag) {
                $clean = ltrim(trim($rawTag), '#');
                if ($clean === '') {
                    continue;
                }
                $normalized = strtolower($clean);
                $hashtag = DB::table('hashtags')->where('normalized_tag', $normalized)->first();

                if ($hashtag === null) {
                    $hashtagId = (string) Str::uuid();
                    DB::table('hashtags')->insert([
                        'id' => $hashtagId,
                        'normalized_tag' => $normalized,
                        'display_tag' => $clean,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    $hashtagId = $hashtag->id;
                }

                DB::table('post_hashtags')->insertOrIgnore([
                    'post_id' => $post->id,
                    'hashtag_id' => $hashtagId,
                ]);
            }

            return $post;
        });

        return response()->json(PostFormatter::formatPost($post, $user->id), 201);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $post = Post::query()
            ->where('id', $id)
            ->where('status', 'published')
            ->firstOrFail();

        $viewer = $request->user();
        if ($viewer !== null) {
            $isBlocked = DB::table('blocks')
                ->where(function ($q) use ($viewer, $post) {
                    $q->where('blocker_user_id', $viewer->id)->where('blocked_user_id', $post->author_user_id);
                })
                ->orWhere(function ($q) use ($viewer, $post) {
                    $q->where('blocker_user_id', $post->author_user_id)->where('blocked_user_id', $viewer->id);
                })
                ->exists();
            abort_if($isBlocked, 404, 'Post not found.');
        }

        if ($post->visibility === 'private') {
            abort_unless($viewer?->id === $post->author_user_id, 403, 'This post is private.');
        } elseif ($post->visibility === 'followers_only' && $viewer?->id !== $post->author_user_id) {
            $follows = $viewer !== null && DB::table('follows')
                ->where('follower_user_id', $viewer->id)
                ->where('target_type', 'user')
                ->where('target_id', $post->author_user_id)
                ->exists();
            abort_unless($follows, 403, 'This post is visible to followers only.');
        }

        return response()->json(PostFormatter::formatPost($post, $viewer?->id));
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $post = Post::findOrFail($id);
        $user = $request->user();
        abort_unless($post->author_user_id === $user->id || $user->isStaff(), 403, 'Not authorized to delete this post.');

        $post->delete();
        CleanupPostMediaJob::dispatch($post->id);

        return response()->json([
            'deleted' => true,
            'id' => $post->id,
        ]);
    }
}
