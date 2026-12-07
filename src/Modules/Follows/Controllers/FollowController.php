<?php

namespace Modules\Follows\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Notifications\Services\FcmPushService;
use Modules\Pets\Models\Pet;
use Modules\Users\Models\User;

class FollowController
{
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;
        $rows = DB::table('follows')
            ->where('follower_user_id', $userId)
            ->get(['target_type', 'target_id']);

        $myPetIds = DB::table('pets')
            ->where('owner_user_id', $userId)
            ->whereNull('deleted_at')
            ->pluck('id')
            ->all();

        $followers = $this->buildFollowersList($userId, $myPetIds);

        return response()->json([
            'followed_pet_ids' => $rows->where('target_type', 'pet')->pluck('target_id')->values()->all(),
            'followed_user_ids' => $rows->where('target_type', 'user')->pluck('target_id')->values()->all(),
            'followers' => $followers,
        ]);
    }

    public function follow(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_type' => ['required', 'in:user,pet'],
            'target_id' => ['required', 'uuid'],
        ]);

        $followerId = $request->user()->id;
        $targetType = $validated['target_type'];
        $targetId = $validated['target_id'];

        if ($targetType === 'user') {
            $targetUser = User::findOrFail($targetId);
            if ($targetUser->id === $followerId) {
                return response()->json([
                    'code' => 'validation_error',
                    'message' => 'You cannot follow your own account.',
                ], 422);
            }
            if ($targetUser->visibility === 'private') {
                return response()->json([
                    'code' => 'forbidden',
                    'message' => 'Cannot follow a private account directly.',
                ], 403);
            }
            $recipientUserId = $targetUser->id;
        } else {
            $pet = Pet::findOrFail($targetId);
            if ($pet->visibility === 'private' && $pet->owner_user_id !== $followerId) {
                return response()->json([
                    'code' => 'forbidden',
                    'message' => 'This pet profile is private.',
                ], 403);
            }
            $recipientUserId = $pet->owner_user_id;
        }

        $isBlocked = DB::table('blocks')
            ->where(function ($q) use ($followerId, $recipientUserId) {
                $q->where('blocker_user_id', $followerId)->where('blocked_user_id', $recipientUserId);
            })
            ->orWhere(function ($q) use ($followerId, $recipientUserId) {
                $q->where('blocker_user_id', $recipientUserId)->where('blocked_user_id', $followerId);
            })
            ->exists();

        if ($isBlocked) {
            return response()->json([
                'code' => 'forbidden',
                'message' => 'Cannot follow this account due to block restrictions.',
            ], 403);
        }

        // Rely on unique constraint ['follower_user_id', 'target_type', 'target_id'] via insertOrIgnore.
        $inserted = DB::table('follows')->insertOrIgnore([
            'id' => (string) Str::uuid(),
            'follower_user_id' => $followerId,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'created_at' => now(),
        ]);

        if ($inserted > 0 && $recipientUserId !== $followerId) {
            $follower = $request->user();
            $actorName = $follower->display_name ?: $follower->username;
            FcmPushService::createAndSend(
                recipientUserId: $recipientUserId,
                actorUserId: $followerId,
                type: 'follow',
                entityType: $targetType,
                entityId: $targetId,
                title: $actorName,
                body: "{$actorName} started following you on PawSocial!",
            );
        }

        return response()->json([
            'following' => true,
            'target_type' => $targetType,
            'target_id' => $targetId,
        ], 201);
    }

    public function unfollow(Request $request, string $targetType, string $targetId): JsonResponse
    {
        if (!in_array($targetType, ['user', 'pet'], true)) {
            return response()->json([
                'code' => 'validation_error',
                'message' => 'Target type must be user or pet.',
            ], 422);
        }

        DB::table('follows')
            ->where('follower_user_id', $request->user()->id)
            ->where('target_type', $targetType)
            ->where('target_id', $targetId)
            ->delete();

        return response()->json([
            'following' => false,
            'target_type' => $targetType,
            'target_id' => $targetId,
        ]);
    }

    public function followers(Request $request, string $id): JsonResponse
    {
        $target = User::findOrFail($id);
        if ($target->visibility === 'private' && $request->user()?->id !== $target->id) {
            return response()->json([
                'code' => 'forbidden',
                'message' => 'This profile is private.',
            ], 403);
        }

        $targetPetIds = DB::table('pets')
            ->where('owner_user_id', $target->id)
            ->whereNull('deleted_at')
            ->when($request->user()?->id !== $target->id, fn ($q) => $q->where('visibility', '!=', 'private'))
            ->pluck('id')
            ->all();

        $followers = $this->buildFollowersList($target->id, $targetPetIds);

        return response()->json([
            'data' => $followers,
            'next_cursor' => null,
        ]);
    }

    /**
     * @param  array<int, string>  $petIds
     * @return array<int, array<string, mixed>>
     */
    private function buildFollowersList(string $userId, array $petIds): array
    {
        $rawFollowers = DB::table('follows')
            ->join('users', 'follows.follower_user_id', '=', 'users.id')
            ->where('users.status', 'active')
            ->where('follows.follower_user_id', '!=', $userId)
            ->where(function ($q) use ($userId, $petIds): void {
                $q->where(function ($uq) use ($userId): void {
                    $uq->where('follows.target_type', 'user')
                        ->where('follows.target_id', $userId);
                });
                if (!empty($petIds)) {
                    $q->orWhere(function ($pq) use ($petIds): void {
                        $pq->where('follows.target_type', 'pet')
                            ->whereIn('follows.target_id', $petIds);
                    });
                }
            })
            ->select([
                'users.id',
                'users.username',
                'users.display_name',
                'users.region_label',
                'follows.target_type',
                'follows.target_id',
                'follows.created_at as followed_at',
            ])
            ->orderByDesc('follows.created_at')
            ->orderByDesc('users.id')
            ->limit(100)
            ->get()
            ->unique('id')
            ->values();

        if ($rawFollowers->isEmpty()) {
            return [];
        }

        $followerIds = $rawFollowers->pluck('id')->all();
        $followerPets = DB::table('pets')
            ->whereIn('owner_user_id', $followerIds)
            ->whereNull('deleted_at')
            ->where('visibility', '!=', 'private')
            ->orderBy('created_at')
            ->get(['id', 'owner_user_id', 'name', 'species_slug', 'avatar_key'])
            ->groupBy('owner_user_id');

        return $rawFollowers->map(function ($row) use ($followerPets): array {
            $firstPet = $followerPets->get($row->id)?->first();
            $avatarKey = $firstPet?->avatar_key;
            if (is_string($avatarKey) && str_starts_with($avatarKey, '/api/')) {
                $avatarKey = url($avatarKey);
            }

            return [
                'id' => $row->id,
                'username' => $row->username,
                'display_name' => $row->display_name,
                'region_label' => $row->region_label,
                'target_type' => $row->target_type,
                'target_id' => $row->target_id,
                'pet_id' => $firstPet?->id,
                'pet_name' => $firstPet?->name,
                'pet_species' => $firstPet?->species_slug,
                'pet_avatar_key' => $avatarKey,
                'followed_at' => $row->followed_at !== null
                    ? Carbon::parse((string) $row->followed_at, 'UTC')->toIso8601String()
                    : null,
            ];
        })->all();
    }
}
