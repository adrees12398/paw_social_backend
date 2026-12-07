<?php

namespace Modules\Posts\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Comments\Models\Comment;
use Modules\Posts\Models\Post;

/**
 * Formats posts and comments with batched engagement counters and viewer state.
 */
class PostFormatter
{
    public static function formatPost(Post $post, ?string $viewerId = null): array
    {
        return self::formatCollection(collect([$post]), $viewerId)[0];
    }

    public static function formatCollection(iterable $posts, ?string $viewerId = null): array
    {
        $items = $posts instanceof Collection ? $posts->values() : collect($posts)->values();
        if ($items->isEmpty()) {
            return [];
        }

        $items->each(function (Post $post): void {
            $post->loadMissing([
                'author:id,firebase_uid,username,display_name,avatar_key',
                'pets:id,name,species_slug,breed_text,avatar_key',
                'media',
                'comments' => fn ($q) => $q
                    ->where('status', 'published')
                    ->with('author:id,username,display_name')
                    ->orderBy('created_at')
                    ->orderBy('id'),
            ]);
        });

        $postIds = $items->pluck('id')->all();

        $likeCounts = DB::table('likes')
            ->whereIn('post_id', $postIds)
            ->select('post_id', DB::raw('COUNT(*) as total'))
            ->groupBy('post_id')
            ->pluck('total', 'post_id');

        $likedPostIds = $viewerId !== null
            ? DB::table('likes')
                ->where('user_id', $viewerId)
                ->whereIn('post_id', $postIds)
                ->pluck('post_id')
                ->flip()
            : collect();

        $savedPostIds = $viewerId !== null
            ? DB::table('saved_posts')
                ->where('user_id', $viewerId)
                ->whereIn('post_id', $postIds)
                ->pluck('post_id')
                ->flip()
            : collect();

        $sharedPostIds = $viewerId !== null
            ? DB::table('post_shares')
                ->where('user_id', $viewerId)
                ->whereIn('post_id', $postIds)
                ->pluck('post_id')
                ->flip()
            : collect();

        $commentIds = $items->flatMap(fn (Post $post) => $post->comments->pluck('id'))->all();
        $viewerCommentReactions = ($viewerId !== null && !empty($commentIds))
            ? DB::table('comment_likes')
                ->where('user_id', $viewerId)
                ->whereIn('comment_id', $commentIds)
                ->pluck('reaction_emoji', 'comment_id')
            : collect();

        return $items->map(function (Post $post) use (
            $viewerId,
            $likeCounts,
            $likedPostIds,
            $savedPostIds,
            $sharedPostIds,
            $viewerCommentReactions,
        ): array {
            $formattedComments = $post->comments->map(function (Comment $comment) use ($viewerCommentReactions): array {
                $viewerReaction = $viewerCommentReactions->get($comment->id);

                return self::formatComment(
                    $comment,
                    $viewerReaction !== null,
                    $viewerReaction ?? $comment->reaction_emoji,
                );
            })->values()->all();

            return [
                'id' => $post->id,
                'author_user_id' => $post->author_user_id,
                'author_firebase_uid' => $post->author?->firebase_uid,
                'is_mine' => $viewerId !== null && $post->author_user_id === $viewerId,
                'caption' => $post->caption,
                'visibility' => $post->visibility,
                'status' => $post->status,
                'context_tag' => $post->context_tag,
                'allow_cheers' => (bool) $post->allow_cheers,
                'likes_count' => (int) ($likeCounts->get($post->id) ?? 0),
                'comments_count' => count($formattedComments),
                'shares_count' => (int) ($post->shares_count ?? 0),
                'is_liked' => $likedPostIds->has($post->id),
                'is_saved' => $savedPostIds->has($post->id),
                'is_shared' => $sharedPostIds->has($post->id),
                'created_at' => $post->created_at?->toIso8601String(),
                'author' => $post->author?->only(['id', 'username', 'display_name', 'avatar_key']),
                'pets' => $post->pets->map(function ($pet) {
                    $row = $pet->only(['id', 'name', 'species_slug', 'breed_text', 'avatar_key']);
                    if (is_string($row['avatar_key'] ?? null) && str_starts_with($row['avatar_key'], '/api/')) {
                        $row['avatar_key'] = url($row['avatar_key']);
                    }

                    return $row;
                })->values()->all(),
                'media' => $post->media->map(fn ($m) => [
                    'id' => $m->id,
                    'media_type' => $m->media_type,
                    'mime_type' => $m->mime_type,
                    'byte_size' => (int) $m->byte_size,
                    'processing_status' => $m->processing_status,
                    'media_url' => $m->media_url,
                ])->values()->all(),
                'comments' => $formattedComments,
            ];
        })->values()->all();
    }

    public static function formatComment(
        Comment $comment,
        bool $isLiked = false,
        ?string $reactionEmoji = null,
    ): array {
        $comment->loadMissing('author:id,username,display_name');

        return [
            'id' => $comment->id,
            'post_id' => $comment->post_id,
            'author_user_id' => $comment->author_user_id,
            'parent_comment_id' => $comment->parent_comment_id,
            'body' => $comment->body,
            'status' => $comment->status,
            'likes_count' => (int) ($comment->likes_count ?? 0),
            'is_liked' => $isLiked,
            'reaction_emoji' => $reactionEmoji ?? $comment->reaction_emoji,
            'is_edited' => (bool) ($comment->is_edited ?? false),
            'is_pinned' => (bool) ($comment->is_pinned ?? false),
            'created_at' => $comment->created_at?->toIso8601String(),
            'author' => $comment->author?->only(['id', 'username', 'display_name']),
        ];
    }
}
