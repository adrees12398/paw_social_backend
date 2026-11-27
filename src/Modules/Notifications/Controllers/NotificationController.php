<?php

namespace Modules\Notifications\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationController
{
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $paginator = DB::table('notifications')
            ->leftJoin('users as actor', 'notifications.actor_user_id', '=', 'actor.id')
            ->where('notifications.recipient_user_id', $userId)
            ->select([
                'notifications.id',
                'notifications.type',
                'notifications.entity_type',
                'notifications.entity_id',
                'notifications.read_at',
                'notifications.created_at',
                'actor.id as actor_id',
                'actor.username as actor_username',
                'actor.display_name as actor_display_name',
            ])
            ->orderByDesc('notifications.created_at')
            ->orderByDesc('notifications.id')
            ->cursorPaginate(25);

        $unreadCount = DB::table('notifications')
            ->where('recipient_user_id', $userId)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'data' => $paginator->items(),
            'unread_count' => $unreadCount,
            'next_cursor' => $paginator->nextCursor()?->encode(),
        ]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $userId = $request->user()->id;

        $notification = DB::table('notifications')->where('id', $id)->first();
        if ($notification === null) {
            return response()->json([
                'code' => 'not_found',
                'message' => 'Notification not found.',
            ], 404);
        }

        if ($notification->recipient_user_id !== $userId) {
            return response()->json([
                'code' => 'forbidden',
                'message' => 'You cannot modify another user\'s notifications.',
            ], 403);
        }

        if ($notification->read_at === null) {
            DB::table('notifications')
                ->where('id', $id)
                ->update(['read_at' => now()]);
        }

        return response()->json(['id' => $id, 'read' => true]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = DB::table('notifications')
            ->where('recipient_user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['updated' => $updated]);
    }
}
