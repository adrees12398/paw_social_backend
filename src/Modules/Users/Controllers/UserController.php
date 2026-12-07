<?php

namespace Modules\Users\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Users\Models\User;

class UserController
{
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'firebase_uid' => $user->firebase_uid,
            'email' => $user->email,
            'username' => $user->username,
            'display_name' => $user->display_name,
            'bio' => $user->bio,
            'region_label' => $user->region_label,
            'locale' => $user->locale,
            'visibility' => $user->visibility,
            'role' => $user->role,
            'created_at' => $user->created_at?->toIso8601String(),
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $target = User::findOrFail($id);
        $viewer = $request->user();

        if ($target->visibility === 'private' && $viewer?->id !== $target->id) {
            return response()->json([
                'code' => 'forbidden',
                'message' => 'This profile is private.',
            ], 403);
        }

        return response()->json([
            'id' => $target->id,
            'username' => $target->username,
            'display_name' => $target->display_name,
            'bio' => $target->bio,
            'region_label' => $target->region_label,
            'visibility' => $target->visibility,
            'created_at' => $target->created_at?->toIso8601String(),
        ]);
    }

    public function updateMe(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'display_name' => ['sometimes', 'string', 'min:2', 'max:60'],
            'bio' => ['nullable', 'string', 'max:300'],
            'region_label' => ['nullable', 'string', 'max:100'],
            'locale' => ['sometimes', 'string', 'max:16'],
            'visibility' => ['sometimes', 'in:public,mutual,private'],
        ]);

        $user = $request->user();
        $user->fill($validated)->save();

        return response()->json([
            'id' => $user->id,
            'username' => $user->username,
            'display_name' => $user->display_name,
            'bio' => $user->bio,
            'region_label' => $user->region_label,
            'locale' => $user->locale,
            'visibility' => $user->visibility,
        ]);
    }

    public function destroyMe(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->forceFill([
            'status' => 'pending_deletion',
            'deletion_scheduled_at' => now()->addDays(30),
        ])->save();

        $user->tokens()->delete();

        return response()->json([
            'status' => 'deletion_scheduled',
            'grace_period_days' => 30,
        ]);
    }

    public function requestExport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'format' => ['sometimes', 'in:zip_json,html_album,summary_pdf'],
            'resolution' => ['sometimes', 'in:original,web_optimized'],
        ]);

        $exportId = (string) \Illuminate\Support\Str::uuid();
        DB::table('data_export_requests')->insert([
            'id' => $exportId,
            'user_id' => $request->user()->id,
            'format' => $validated['format'] ?? 'zip_json',
            'resolution' => $validated['resolution'] ?? 'original',
            'status' => 'queued',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'export_id' => $exportId,
            'status' => 'queued',
        ], 202);
    }
}
