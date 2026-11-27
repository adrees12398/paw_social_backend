<?php

namespace Modules\Moderation\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Comments\Models\Comment;
use Modules\Moderation\Models\Report;
use Modules\Pets\Models\Pet;
use Modules\Posts\Models\Post;
use Modules\Users\Models\User;

class SafetyController
{
    public function report(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'target_type' => ['required', 'in:post,comment,user,pet'],
            'target_id' => ['required', 'uuid'],
            'reason' => ['required', 'string', 'min:2', 'max:64'],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        $exists = match ($validated['target_type']) {
            'post' => Post::where('id', $validated['target_id'])->exists(),
            'comment' => Comment::where('id', $validated['target_id'])->exists(),
            'user' => User::where('id', $validated['target_id'])->exists(),
            'pet' => Pet::where('id', $validated['target_id'])->exists(),
        };

        if (!$exists) {
            return response()->json([
                'code' => 'not_found',
                'message' => 'Reported target could not be found.',
            ], 404);
        }

        // Urgent escalation for animal welfare reports per PRD Section 9.
        $status = $validated['reason'] === 'animal_abuse_or_neglect'
            ? 'urgent_escalation'
            : 'pending';

        $report = Report::create([
            'reporter_user_id' => $request->user()->id,
            'target_type' => $validated['target_type'],
            'target_id' => $validated['target_id'],
            'reason' => $validated['reason'],
            'details' => $validated['details'] ?? null,
            'status' => $status,
        ]);

        return response()->json($report, 201);
    }

    public function block(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'blocked_user_id' => ['required', 'uuid'],
            'reason' => ['nullable', 'string', 'max:80'],
        ]);

        $blockerId = $request->user()->id;
        $blockedId = $validated['blocked_user_id'];

        if ($blockerId === $blockedId) {
            return response()->json([
                'code' => 'validation_error',
                'message' => 'You cannot block your own account.',
            ], 422);
        }

        User::findOrFail($blockedId);

        DB::transaction(function () use ($blockerId, $blockedId, $validated) {
            DB::table('blocks')->insertOrIgnore([
                'id' => (string) Str::uuid(),
                'blocker_user_id' => $blockerId,
                'blocked_user_id' => $blockedId,
                'reason' => $validated['reason'] ?? null,
                'created_at' => now(),
            ]);

            // Sever active follow relationships between the two users.
            DB::table('follows')
                ->where('target_type', 'user')
                ->where(function ($q) use ($blockerId, $blockedId) {
                    $q->where(function ($sub) use ($blockerId, $blockedId) {
                        $sub->where('follower_user_id', $blockerId)->where('target_id', $blockedId);
                    })->orWhere(function ($sub) use ($blockerId, $blockedId) {
                        $sub->where('follower_user_id', $blockedId)->where('target_id', $blockerId);
                    });
                })
                ->delete();
        });

        return response()->json([
            'blocked' => true,
            'blocked_user_id' => $blockedId,
        ], 201);
    }

    public function unblock(Request $request, string $userId): JsonResponse
    {
        DB::table('blocks')
            ->where('blocker_user_id', $request->user()->id)
            ->where('blocked_user_id', $userId)
            ->delete();

        return response()->json([
            'blocked' => false,
            'blocked_user_id' => $userId,
        ]);
    }

    public function blockedList(Request $request): JsonResponse
    {
        $rows = DB::table('blocks')
            ->join('users', 'blocks.blocked_user_id', '=', 'users.id')
            ->where('blocks.blocker_user_id', $request->user()->id)
            ->orderByDesc('blocks.created_at')
            ->get([
                'blocks.blocked_user_id',
                'users.username',
                'users.display_name',
                'blocks.reason',
                'blocks.created_at',
            ]);

        return response()->json(['data' => $rows]);
    }
}
