<?php

namespace Modules\Feed\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Posts\Models\Post;
use Modules\Posts\Support\PostFormatter;

class FeedController
{
    public function index(Request $request): JsonResponse
    {
        $viewer = $request->user();
        $tab = $request->query('tab', 'recommended');

        $blockedIds = $viewer !== null
            ? DB::table('blocks')
                ->where('blocker_user_id', $viewer->id)
                ->pluck('blocked_user_id')
                ->merge(
                    DB::table('blocks')
                        ->where('blocked_user_id', $viewer->id)
                        ->pluck('blocker_user_id')
                )
                ->unique()
                ->all()
            : [];

        $followedUserIds = $viewer !== null
            ? DB::table('follows')
                ->where('follower_user_id', $viewer->id)
                ->where('target_type', 'user')
                ->pluck('target_id')
                ->all()
            : [];

        $followedPetIds = $viewer !== null
            ? DB::table('follows')
                ->where('follower_user_id', $viewer->id)
                ->where('target_type', 'pet')
                ->pluck('target_id')
                ->all()
            : [];

        $query = Post::query()
            ->where('status', 'published')
            ->when(!empty($blockedIds), fn ($q) => $q->whereNotIn('author_user_id', $blockedIds));

        if ($tab === 'following' && $viewer !== null) {
            $query->where(function ($sub) use ($viewer, $followedUserIds, $followedPetIds) {
                $sub->where('author_user_id', $viewer->id);
                if (!empty($followedUserIds)) {
                    $sub->orWhere(function ($fq) use ($followedUserIds) {
                        $fq->whereIn('author_user_id', $followedUserIds)
                            ->whereIn('visibility', ['public', 'followers_only']);
                    });
                }
                if (!empty($followedPetIds)) {
                    $sub->orWhereHas('pets', fn ($pq) => $pq->whereIn('pets.id', $followedPetIds));
                }
            });
        } else {
            $query->where(function ($sub) use ($viewer, $followedUserIds) {
                $sub->where('visibility', 'public');
                if ($viewer !== null) {
                    $sub->orWhere('author_user_id', $viewer->id);
                    if (!empty($followedUserIds)) {
                        $sub->orWhere(function ($fq) use ($followedUserIds) {
                            $fq->whereIn('author_user_id', $followedUserIds)
                                ->where('visibility', 'followers_only');
                        });
                    }
                }
            });
        }

        $paginator = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(20);

        return response()->json([
            'data' => PostFormatter::formatCollection($paginator->items(), $viewer?->id),
            'next_cursor' => $paginator->nextCursor()?->encode(),
        ]);
    }
}
