<?php

namespace Modules\Feed\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Posts\Models\Post;

class FeedController
{
    public function index(Request $request): JsonResponse
    {
        $viewer = $request->user();
        $blockedIds = $viewer === null
            ? []
            : DB::table('blocks')
                ->where('blocker_user_id', $viewer->id)
                ->pluck('blocked_user_id')
                ->all();

        $query = Post::query()
            ->with(['author:id,username,display_name', 'pets:id,name,species_slug,breed_text', 'media'])
            ->where('status', 'published')
            ->where('visibility', 'public')
            ->when(!empty($blockedIds), fn ($q) => $q->whereNotIn('author_user_id', $blockedIds))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $paginator = $query->cursorPaginate(20);

        return response()->json([
            'data' => $paginator->items(),
            'next_cursor' => $paginator->nextCursor()?->encode(),
        ]);
    }
}
