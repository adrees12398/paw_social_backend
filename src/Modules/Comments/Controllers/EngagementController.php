<?php

namespace Modules\Comments\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Comments\Models\Comment;
use Modules\Notifications\Services\FcmPushService;
use Modules\Posts\Models\Post;
use Modules\Posts\Support\PostFormatter;

class EngagementController
{
    public function like(Request $request, string $id): JsonResponse
    {
        $post = $this->findAccessiblePost($id, $request->user()?->id);
        $user = $request->user();

        $inserted = DB::table('likes')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'post_id' => $post->id,
            'user_id' => $user->id,
            'created_at' => now(),
        ]);

        if ($inserted > 0 && $post->author_user_id !== $user->id) {
            $actorName = $user->display_name ?: $user->username;
            FcmPushService::createAndSend(
                recipientUserId: $post->author_user_id,
                actorUserId: $user->id,
                type: 'cheer',
                entityType: 'post',
                entityId: $post->id,
                title: $actorName,
                body: "{$actorName} cheered your post!",
            );
        }

        return response()->json([
            'post_id' => $post->id,
            'is_liked' => true,
            'likes_count' => $this->countLikes($post->id),
        ], 201);
    }

    public function unlike(Request $request, string $id): JsonResponse
    {
        $post = $this->findAccessiblePost($id, $request->user()?->id);

        DB::table('likes')
            ->where('post_id', $post->id)
            ->where('user_id', $request->user()->id)
            ->delete();

        return response()->json([
            'post_id' => $post->id,
            'is_liked' => false,
            'likes_count' => $this->countLikes($post->id),
        ]);
    }

    public function save(Request $request, string $id): JsonResponse
    {
        $post = $this->findAccessiblePost($id, $request->user()?->id);

        DB::table('saved_posts')->insertOrIgnore([
            'user_id' => $request->user()->id,
            'post_id' => $post->id,
            'created_at' => now(),
        ]);

        return response()->json(['post_id' => $post->id, 'is_saved' => true], 201);
    }

    public function unsave(Request $request, string $id): JsonResponse
    {
        $post = $this->findAccessiblePost($id, $request->user()?->id);

        DB::table('saved_posts')
            ->where('user_id', $request->user()->id)
            ->where('post_id', $post->id)
            ->delete();

        return response()->json(['post_id' => $post->id, 'is_saved' => false]);
    }

    public function share(Request $request, string $id): JsonResponse
    {
        $post = $this->findAccessiblePost($id, $request->user()?->id);
        $inserted = DB::table('post_shares')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'post_id' => $post->id,
            'user_id' => $request->user()->id,
            'created_at' => now(),
        ]);

        if ($inserted > 0) {
            $post->increment('shares_count');
            $post->refresh();
        }

        return response()->json([
            'post_id' => $post->id,
            'shares_count' => (int) $post->shares_count,
            'is_shared' => true,
        ], $inserted > 0 ? 201 : 200);
    }

    public function commentsIndex(Request $request, string $id): JsonResponse
    {
        $post = $this->findAccessiblePost($id, $request->user()?->id);
        $viewerId = $request->user()?->id;

        $paginator = Comment::query()
            ->with('author:id,username,display_name')
            ->where('post_id', $post->id)
            ->where('status', 'published')
            ->orderByDesc('is_pinned')
            ->orderBy('created_at')
            ->orderBy('id')
            ->cursorPaginate(30);

        $comments = collect($paginator->items());
        $viewerReactions = ($viewerId !== null && $comments->isNotEmpty())
            ? DB::table('comment_likes')
                ->where('user_id', $viewerId)
                ->whereIn('comment_id', $comments->pluck('id')->all())
                ->pluck('reaction_emoji', 'comment_id')
            : collect();

        return response()->json([
            'data' => $comments->map(function (Comment $comment) use ($viewerReactions): array {
                $viewerEmoji = $viewerReactions->get($comment->id);

                return PostFormatter::formatComment(
                    $comment,
                    $viewerEmoji !== null,
                    $viewerEmoji ?? $comment->reaction_emoji,
                );
            })->values()->all(),
            'next_cursor' => $paginator->nextCursor()?->encode(),
        ]);
    }

    public function commentStore(Request $request, string $id): JsonResponse
    {
        $post = $this->findAccessiblePost($id, $request->user()?->id);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
            'parent_comment_id' => ['nullable', 'uuid'],
        ]);

        $parent = null;
        if (!empty($validated['parent_comment_id'])) {
            $parent = Comment::where('id', $validated['parent_comment_id'])
                ->where('post_id', $post->id)
                ->first();
            abort_if($parent === null, 422, 'Parent comment does not belong to this post.');
        }

        $user = $request->user();
        $comment = Comment::create([
            'post_id' => $post->id,
            'author_user_id' => $user->id,
            'parent_comment_id' => $validated['parent_comment_id'] ?? null,
            'body' => trim($validated['body']),
            'status' => 'published',
            'likes_count' => 0,
            'is_edited' => false,
            'is_pinned' => false,
        ]);

        $actorName = $user->display_name ?: $user->username;
        if ($post->author_user_id !== $user->id) {
            FcmPushService::createAndSend(
                recipientUserId: $post->author_user_id,
                actorUserId: $user->id,
                type: 'comment',
                entityType: 'post',
                entityId: $post->id,
                title: $actorName,
                body: 'commented: "' . Str::limit($comment->body, 80) . '"',
            );
        }

        if ($parent !== null &&
            $parent->author_user_id !== $user->id &&
            $parent->author_user_id !== $post->author_user_id) {
            FcmPushService::createAndSend(
                recipientUserId: $parent->author_user_id,
                actorUserId: $user->id,
                type: 'comment',
                entityType: 'post',
                entityId: $post->id,
                title: $actorName,
                body: 'replied: "' . Str::limit($comment->body, 80) . '"',
            );
        }

        return response()->json(PostFormatter::formatComment($comment, false, null), 201);
    }

    public function commentUpdate(Request $request, string $id, string $commentId): JsonResponse
    {
        $post = $this->findAccessiblePost($id, $request->user()?->id);
        $comment = Comment::where('id', $commentId)->where('post_id', $post->id)->firstOrFail();

        abort_unless($comment->author_user_id === $request->user()->id, 403, 'You can only edit your own comments.');

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
        ]);

        $comment->update([
            'body' => trim($validated['body']),
            'is_edited' => true,
        ]);

        $viewerEmoji = DB::table('comment_likes')
            ->where('comment_id', $comment->id)
            ->where('user_id', $request->user()->id)
            ->value('reaction_emoji');

        return response()->json(
            PostFormatter::formatComment($comment->fresh(), $viewerEmoji !== null, $viewerEmoji ?? $comment->reaction_emoji),
        );
    }

    public function commentDestroy(Request $request, string $id, string $commentId): JsonResponse
    {
        $post = $this->findAccessiblePost($id, $request->user()?->id);
        $comment = Comment::where('id', $commentId)->where('post_id', $post->id)->firstOrFail();
        $user = $request->user();

        abort_unless(
            $comment->author_user_id === $user->id || $post->author_user_id === $user->id || $user->isStaff(),
            403,
            'Not authorized to delete this comment.',
        );

        DB::transaction(function () use ($comment): void {
            Comment::where('parent_comment_id', $comment->id)->delete();
            $comment->delete();
        });

        return response()->json([
            'deleted' => true,
            'id' => $commentId,
        ]);
    }

    public function commentReact(Request $request, string $id, string $commentId): JsonResponse
    {
        $post = $this->findAccessiblePost($id, $request->user()?->id);
        $comment = Comment::where('id', $commentId)->where('post_id', $post->id)->firstOrFail();
        $user = $request->user();

        $validated = $request->validate([
            'emoji' => ['nullable', 'string', 'max:16'],
        ]);

        $emoji = isset($validated['emoji']) ? trim($validated['emoji']) : '❤️';
        if ($emoji === '') {
            $emoji = '❤️';
        }

        $existing = DB::table('comment_likes')
            ->where('comment_id', $comment->id)
            ->where('user_id', $user->id)
            ->first();

        $isLiked = true;
        $activeEmoji = $emoji;

        if ($existing !== null) {
            if (!isset($validated['emoji']) || $existing->reaction_emoji === $emoji) {
                DB::table('comment_likes')->where('id', $existing->id)->delete();
                $isLiked = false;
                $activeEmoji = null;
            } else {
                DB::table('comment_likes')
                    ->where('id', $existing->id)
                    ->update(['reaction_emoji' => $emoji]);
            }
        } else {
            DB::table('comment_likes')->insert([
                'id' => (string) Str::uuid(),
                'comment_id' => $comment->id,
                'user_id' => $user->id,
                'reaction_emoji' => $emoji,
                'created_at' => now(),
            ]);

            if ($comment->author_user_id !== $user->id) {
                $actorName = $user->display_name ?: $user->username;
                FcmPushService::createAndSend(
                    recipientUserId: $comment->author_user_id,
                    actorUserId: $user->id,
                    type: 'cheer',
                    entityType: 'post',
                    entityId: $post->id,
                    title: $actorName,
                    body: "reacted {$emoji} to your comment",
                );
            }
        }

        $likesCount = $this->syncCommentReactionMetrics($comment);

        return response()->json([
            'comment_id' => $comment->id,
            'likes_count' => $likesCount,
            'is_liked' => $isLiked,
            'reaction_emoji' => $activeEmoji,
        ]);
    }

    public function commentUnreact(Request $request, string $id, string $commentId): JsonResponse
    {
        $post = $this->findAccessiblePost($id, $request->user()?->id);
        $comment = Comment::where('id', $commentId)->where('post_id', $post->id)->firstOrFail();

        DB::table('comment_likes')
            ->where('comment_id', $comment->id)
            ->where('user_id', $request->user()->id)
            ->delete();

        $likesCount = $this->syncCommentReactionMetrics($comment);

        return response()->json([
            'comment_id' => $comment->id,
            'likes_count' => $likesCount,
            'is_liked' => false,
            'reaction_emoji' => null,
        ]);
    }

    public function commentPin(Request $request, string $id, string $commentId): JsonResponse
    {
        $post = $this->findAccessiblePost($id, $request->user()?->id);
        $comment = Comment::where('id', $commentId)->where('post_id', $post->id)->firstOrFail();
        $user = $request->user();

        abort_unless(
            $post->author_user_id === $user->id || $user->isStaff(),
            403,
            'Only the post author can pin comments.',
        );

        abort_if($comment->parent_comment_id !== null, 422, 'Only top-level comments can be pinned.');

        $nextPinned = !$comment->is_pinned;

        DB::transaction(function () use ($post, $comment, $nextPinned): void {
            if ($nextPinned) {
                Comment::where('post_id', $post->id)
                    ->where('id', '!=', $comment->id)
                    ->update(['is_pinned' => false]);
            }
            $comment->update(['is_pinned' => $nextPinned]);
        });

        return response()->json([
            'comment_id' => $comment->id,
            'is_pinned' => $nextPinned,
        ]);
    }

    private function syncCommentReactionMetrics(Comment $comment): int
    {
        $likesCount = (int) DB::table('comment_likes')
            ->where('comment_id', $comment->id)
            ->count();

        $latestEmoji = DB::table('comment_likes')
            ->where('comment_id', $comment->id)
            ->orderByDesc('created_at')
            ->value('reaction_emoji');

        $comment->update([
            'likes_count' => $likesCount,
            'reaction_emoji' => $latestEmoji,
        ]);

        return $likesCount;
    }

    private function countLikes(string $postId): int
    {
        return (int) DB::table('likes')->where('post_id', $postId)->count();
    }

    private function findAccessiblePost(string $postId, ?string $viewerId): Post
    {
        $post = Post::where('id', $postId)->where('status', 'published')->firstOrFail();

        if ($viewerId !== null) {
            $isBlocked = DB::table('blocks')
                ->where(function ($q) use ($viewerId, $post) {
                    $q->where('blocker_user_id', $viewerId)->where('blocked_user_id', $post->author_user_id);
                })
                ->orWhere(function ($q) use ($viewerId, $post) {
                    $q->where('blocker_user_id', $post->author_user_id)->where('blocked_user_id', $viewerId);
                })
                ->exists();

            abort_if($isBlocked, 404, 'Post is not available.');
        }

        if ($post->visibility === 'private') {
            abort_unless($viewerId === $post->author_user_id, 403, 'This post is private.');
        } elseif ($post->visibility === 'followers_only' && $viewerId !== $post->author_user_id) {
            $follows = $viewerId !== null && DB::table('follows')
                ->where('follower_user_id', $viewerId)
                ->where('target_type', 'user')
                ->where('target_id', $post->author_user_id)
                ->exists();
            abort_unless($follows, 403, 'This post is visible to followers only.');
        }

        return $post;
    }
}
