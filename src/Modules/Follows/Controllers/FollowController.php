<?php

namespace Modules\Follows\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Pets\Models\Pet;
use Modules\Users\Models\User;

class FollowController
{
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
            DB::table('notifications')->insert([
                'id' => (string) Str::uuid(),
                'recipient_user_id' => $recipientUserId,
                'actor_user_id' => $followerId,
                'type' => 'follow',
                'entity_type' => $targetType,
                'entity_id' => $targetId,
                'created_at' => now(),
            ]);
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

        $paginator = DB::table('follows')
            ->join('users', 'follows.follower_user_id', '=', 'users.id')
            ->where('follows.target_type', 'user')
            ->where('follows.target_id', $target->id)
            ->where('users.status', 'active')
            ->select([
                'users.id',
                'users.username',
                'users.display_name',
                'follows.created_at as followed_at',
            ])
            ->orderByDesc('follows.created_at')
            ->orderByDesc('users.id')
            ->cursorPaginate(20);

        return response()->json([
            'data' => $paginator->items(),
            'next_cursor' => $paginator->nextCursor()?->encode(),
        ]);
    }
}
