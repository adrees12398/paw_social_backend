<?php

namespace Modules\Discovery\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Pets\Models\Pet;
use Modules\Posts\Models\Post;
use Modules\Posts\Support\PostFormatter;
use Modules\Users\Models\User;

class DiscoveryController
{
    public function species(): JsonResponse
    {
        $species = DB::table('species_taxonomy')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get(['slug', 'name', 'category']);

        return response()->json(['data' => $species]);
    }

    public function explore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'species' => ['nullable', 'exists:species_taxonomy,slug'],
        ]);

        $blockedIds = $this->blockedUserIds($request->user()?->id);

        $query = Post::query()
            ->with(['author:id,username,display_name', 'pets:id,name,species_slug,breed_text', 'media'])
            ->where('status', 'published')
            ->where('visibility', 'public')
            ->when(!empty($blockedIds), fn ($q) => $q->whereNotIn('author_user_id', $blockedIds))
            ->when(!empty($validated['species']), function ($q) use ($validated) {
                $q->whereHas('pets', fn ($pq) => $pq->where('species_slug', $validated['species']));
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $paginator = $query->cursorPaginate(20);

        return response()->json([
            'data' => PostFormatter::formatCollection($paginator->items(), $request->user()?->id),
            'next_cursor' => $paginator->nextCursor()?->encode(),
        ]);
    }

    public function search(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'species' => ['nullable', 'exists:species_taxonomy,slug'],
            'type' => ['sometimes', 'in:all,pets,users,posts,hashtags'],
        ]);

        $term = trim((string) ($validated['q'] ?? ''));
        $type = $validated['type'] ?? 'all';
        $blockedIds = $this->blockedUserIds($request->user()?->id);
        $like = DB::connection()->getDriverName() === 'pgsql' ? 'ILIKE' : 'LIKE';

        $results = [];

        if ($type === 'all' || $type === 'pets') {
            $results['pets'] = Pet::query()
                ->with('owner:id,display_name,username,region_label')
                ->where('visibility', 'public')
                ->when(!empty($blockedIds), fn ($q) => $q->whereNotIn('owner_user_id', $blockedIds))
                ->when(!empty($validated['species']), fn ($q) => $q->where('species_slug', $validated['species']))
                ->when($term !== '', function ($q) use ($term, $like) {
                    $q->where(function ($sub) use ($term, $like) {
                        $sub->where('name', $like, "%{$term}%")
                            ->orWhere('breed_text', $like, "%{$term}%")
                            ->orWhere('handle', $like, "%{$term}%");
                    });
                })
                ->limit(15)
                ->get(['id', 'owner_user_id', 'name', 'handle', 'species_slug', 'breed_text', 'bio', 'avatar_key', 'visibility'])
                ->map(function (Pet $pet) {
                    $row = $pet->toArray();
                    if (is_string($row['avatar_key'] ?? null) && str_starts_with($row['avatar_key'], '/api/')) {
                        $row['avatar_key'] = url($row['avatar_key']);
                    }

                    return $row;
                })
                ->values();
        }

        if ($type === 'all' || $type === 'users') {
            $results['users'] = User::query()
                ->where('visibility', 'public')
                ->where('status', 'active')
                ->when(!empty($blockedIds), fn ($q) => $q->whereNotIn('id', $blockedIds))
                ->when($term !== '', function ($q) use ($term, $like) {
                    $q->where(function ($sub) use ($term, $like) {
                        $sub->where('username', $like, '%' . ltrim(strtolower($term), '@') . '%')
                            ->orWhere('display_name', $like, "%{$term}%");
                    });
                })
                ->limit(15)
                ->get(['id', 'username', 'display_name', 'region_label']);
        }

        if ($type === 'all' || $type === 'hashtags') {
            $normalized = ltrim(strtolower($term), '#');
            $results['hashtags'] = DB::table('hashtags')
                ->when($normalized !== '', fn ($q) => $q->where('normalized_tag', $like, "%{$normalized}%"))
                ->orderBy('normalized_tag')
                ->limit(15)
                ->get(['id', 'normalized_tag', 'display_tag']);
        }

        if ($type === 'all' || $type === 'posts') {
            $results['posts'] = Post::query()
                ->with(['author:id,username,display_name', 'pets:id,name,species_slug'])
                ->where('status', 'published')
                ->where('visibility', 'public')
                ->when(!empty($blockedIds), fn ($q) => $q->whereNotIn('author_user_id', $blockedIds))
                ->when($term !== '', fn ($q) => $q->where('caption', $like, "%{$term}%"))
                ->orderByDesc('created_at')
                ->limit(15)
                ->get();
        }

        return response()->json(['data' => $results]);
    }

    public function hashtag(Request $request, string $tag): JsonResponse
    {
        $normalized = preg_replace('/[^a-z0-9_]/', '', strtolower(ltrim(trim($tag), '#'))) ?? '';
        $blockedIds = $this->blockedUserIds($request->user()?->id);

        $hashtag = DB::table('hashtags')->where('normalized_tag', $normalized)->first();
        if ($hashtag === null) {
            return response()->json([
                'tag' => $normalized,
                'data' => [],
                'next_cursor' => null,
            ]);
        }

        $paginator = Post::query()
            ->with(['author:id,username,display_name', 'pets:id,name,species_slug', 'media'])
            ->join('post_hashtags', 'posts.id', '=', 'post_hashtags.post_id')
            ->where('post_hashtags.hashtag_id', $hashtag->id)
            ->where('posts.status', 'published')
            ->where('posts.visibility', 'public')
            ->when(!empty($blockedIds), fn ($q) => $q->whereNotIn('posts.author_user_id', $blockedIds))
            ->select('posts.*')
            ->orderByDesc('posts.created_at')
            ->orderByDesc('posts.id')
            ->cursorPaginate(20);

        return response()->json([
            'tag' => $hashtag->display_tag,
            'data' => PostFormatter::formatCollection($paginator->items(), $request->user()?->id),
            'next_cursor' => $paginator->nextCursor()?->encode(),
        ]);
    }

    private function blockedUserIds(?string $viewerId): array
    {
        if ($viewerId === null) {
            return [];
        }

        $blockedByViewer = DB::table('blocks')
            ->where('blocker_user_id', $viewerId)
            ->pluck('blocked_user_id')
            ->all();

        $blockingViewer = DB::table('blocks')
            ->where('blocked_user_id', $viewerId)
            ->pluck('blocker_user_id')
            ->all();

        return array_values(array_unique(array_merge($blockedByViewer, $blockingViewer)));
    }
}
