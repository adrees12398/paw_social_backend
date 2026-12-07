<?php

namespace Modules\Notifications\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NotificationController
{
    public function index(Request $request): JsonResponse
    {
        $paginator = DB::table('notifications as n')
            ->leftJoin('users as actor', 'actor.id', '=', 'n.actor_user_id')
            ->where('n.recipient_user_id', $request->user()->id)
            ->orderByDesc('n.created_at')
            ->orderByDesc('n.id')
            ->select([
                'n.id',
                'n.recipient_user_id',
                'n.actor_user_id',
                'n.type',
                'n.entity_type',
                'n.entity_id',
                'n.read_at',
                'n.created_at',
                'actor.display_name as actor_name',
                'actor.username as actor_username',
            ])
            ->cursorPaginate(30);

        $items = collect($paginator->items());
        $actorIds = $items->pluck('actor_user_id')->filter()->unique()->values()->all();
        $actorPets = !empty($actorIds)
            ? DB::table('pets')
                ->whereIn('owner_user_id', $actorIds)
                ->whereNull('deleted_at')
                ->where('visibility', '!=', 'private')
                ->orderBy('created_at')
                ->get(['id', 'owner_user_id', 'name'])
                ->groupBy('owner_user_id')
            : collect();

        $enriched = $items->map(function ($row) use ($actorPets) {
            $firstPet = $actorPets->get($row->actor_user_id)?->first();
            $row->actor_pet_id = $firstPet?->id;
            $row->actor_pet_name = $firstPet?->name;
            if ($row->created_at !== null) {
                $row->created_at = Carbon::parse((string) $row->created_at, 'UTC')->toIso8601String();
            }
            if ($row->read_at !== null) {
                $row->read_at = Carbon::parse((string) $row->read_at, 'UTC')->toIso8601String();
            }

            return $row;
        })->values()->all();

        return response()->json([
            'data' => $enriched,
            'next_cursor' => $paginator->nextCursor()?->encode(),
        ]);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $updated = DB::table('notifications')
            ->where('id', $id)
            ->where('recipient_user_id', $request->user()->id)
            ->update(['read_at' => now()]);

        abort_unless($updated > 0, 404, 'Notification not found.');

        return response()->json(['id' => $id, 'read_at' => now()->toIso8601String()]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        DB::table('notifications')
            ->where('recipient_user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['status' => 'ok']);
    }

    public function registerDeviceToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'min:10', 'max:512'],
            'platform' => ['nullable', 'in:android,ios,web'],
        ]);

        $userId = $request->user()->id;
        $now = now();

        $existing = DB::table('device_tokens')
            ->where('token', $validated['token'])
            ->first();

        if ($existing !== null) {
            DB::table('device_tokens')
                ->where('id', $existing->id)
                ->update([
                    'user_id' => $userId,
                    'platform' => $validated['platform'] ?? 'android',
                    'last_seen_at' => $now,
                    'updated_at' => $now,
                ]);

            return response()->json([
                'id' => $existing->id,
                'registered' => true,
            ]);
        }

        $id = (string) Str::uuid();
        DB::table('device_tokens')->insert([
            'id' => $id,
            'user_id' => $userId,
            'token' => $validated['token'],
            'platform' => $validated['platform'] ?? 'android',
            'last_seen_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return response()->json([
            'id' => $id,
            'registered' => true,
        ], 201);
    }

    public function unregisterDeviceToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:512'],
        ]);

        DB::table('device_tokens')
            ->where('user_id', $request->user()->id)
            ->where('token', $validated['token'])
            ->delete();

        return response()->json(['unregistered' => true]);
    }
}
