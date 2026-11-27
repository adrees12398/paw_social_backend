<?php

namespace Modules\Comments\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Comments\Models\Comment;
use Modules\Posts\Models\Post;

class EngagementController
{
    public function like(Request $request, string $id): JsonResponse
    {
        $post = Post::findOrFail($id);
        $userId = $request->user()->id;

        if ($denied = $this->authorizePostAccess($post, $userId)) {
            return $denied;
        }

        if (!$post->allow_cheers) {
            return response()->json([
                'code' => 'cheers_disabled',
                'message' => 'Cheers are disabled on this post.',
            ], 403);
        }

        $inserted = DB::table('likes')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'post_id' => $post->id,
            'user_id' => $userId,
            'created_at' => now(),
        ]);

        if ($inserted > 0 && $post->author_user_id !== $userId) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'recipient_user_id' => $post->author_user_id,
                'actor_user_id' => $userId,
                'type' => 'cheer',
                'entity_type' => 'post',
                'entity_id' => $post->id,
                'created_at' => now(),
            ]);
        }

        return response()->json([
            'post_id' => $post->id,
            'liked' => true,
            'likes_count' => DB::table('likes')->where('post_id', $post->id)->count(),
        ]);
    }

    public function unlike(Request $request, string $id): JsonResponse
    {
        $post = Post::findOrFail($id);
        $userId = $request->user()->id;

        if ($denied = $this->authorizePostAccess($post, $userId)) {
            return $denied;
        }

        DB::table('likes')
            ->where('post_id', $post->id)
            ->where('user_id', $userId)
            ->delete();

        return response()->json([
            'post_id' => $post->id,
            'liked' => false,
            'likes_count' => DB::table('likes')->where('post_id', $post->id)->count(),
        ]);
    }

    public function commentsIndex(Request $request, string $id): JsonResponse
    {
        $post = Post::findOrFail($id);
        $viewerId = $request->user()?->id;

        if ($denied = $this->authorizePostAccess($post, $viewerId)) {
            return $denied;
        }

        $paginator = Comment::query()
            ->with('author:id,username,display_name')
            ->where('post_id', $post->id)
            ->where('status', 'published')
            ->orderBy('created_at')
            ->orderBy('id')
            ->cursorPaginate(20);

        return response()->json([
            'data' => $paginator->items(),
            'next_cursor' => $paginator->nextCursor()?->encode(),
        ]);
    }

    public function commentStore(Request $request, string $id): JsonResponse
    {
        $post = Post::findOrFail($id);
        $userId = $request->user()->id;

        if ($denied = $this->authorizePostAccess($post, $userId)) {
            return $denied;
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:1000'],
            'parent_comment_id' => ['nullable', 'uuid'],
        ]);

        if (!empty($validated['parent_comment_id'])) {
            $parentExists = Comment::where('id', $validated['parent_comment_id'])
                ->where('post_id', $post->id)
                ->exists();
            if (!$parentExists) {
                return response()->json([
                    'code' => 'validation_error',
                    'message' => 'Parent comment does not belong to this post.',
                ], 422);
            }
        }

        $comment = Comment::create([
            'post_id' => $post->id,
            'author_user_id' => $userId,
            'parent_comment_id' => $validated['parent_comment_id'] ?? null,
            'body' => trim($validated['body']),
            'status' => 'published',
        ]);

        if ($post->author_user_id !== $userId) {
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'recipient_user_id' => $post->author_user_id,
                'actor_user_id' => $userId,
                'type' => 'comment',
                'entity_type' => 'post',
                'entity_id' => $post->id,
                'created_at' => now(),
            ]);
        }

        return response()->json($comment->load('author:id,username,display_name'), 201);
    }

    public function savePost(Request $request, string $id): JsonResponse
    {
        $post = Post::findOrFail($id);
        $userId = $request->user()->id;

        if ($denied = $this->authorizePostAccess($post, $userId)) {
            return $denied;
        }

        DB::table('saved_posts')->insertOrIgnore([
            'user_id' => $userId,
            'post_id' => $post->id,
            'created_at' => now(),
        ]);

        return response()->json(['post_id' => $post->id, 'saved' => true]);
    }

    public function unsavePost(Request $request, string $id): JsonResponse
    {
        $post = Post::findOrFail($id);
        $userId = $request->user()->id;

        DB::table('saved_posts')
            ->where('user_id', $userId)
            ->where('post_id', $post->id)
            ->delete();

        return response()->json(['post_id' => $post->id, 'saved' => false]);
    }

    private function authorizePostAccess(Post $post, ?string $viewerId): ?JsonResponse
    {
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

        if ($viewerId !== null && $post->author_user_id !== $viewerId) {
            $blocked = DB::table('blocks')
                ->where(function ($q) use ($viewerId, $post) {
                    $q->where('blocker_user_id', $viewerId)
                        ->where('blocked_user_id', $post->author_user_id);
                })
                ->orWhere(function ($q) use ($viewerId, $post) {
                    $q->where('blocker_user_id', $post->author_user_id)
                        ->where('blocked_user_id', $viewerId);
                })
                ->exists();

            if ($blocked) {
                return response()->json([
                    'code' => 'forbidden',
                    'message' => 'Content unavailable due to block settings.',
                ], 403);
            }

            if ($post->visibility === 'followers_only') {
                $follows = DB::table('follows')
                    ->where('follower_user_id', $viewerId)
                    ->where('target_type', 'user')
                    ->where('target_id', $post->author_user_id)
                    ->exists();
                if (!$follows) {
                    return response()->json([
                        'code' => 'forbidden',
                        'message' => 'Only followers can access this post.',
                    ], 403);
                }
            }
        }

        return null;
    }
}
