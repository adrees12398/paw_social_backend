<?php

namespace Modules\Admin\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Comments\Models\Comment;
use Modules\Moderation\Models\Report;
use Modules\Posts\Models\Post;
use Modules\Users\Models\User;

class AdminModerationController
{
    public function reports(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'in:pending,urgent_escalation,resolved,dismissed'],
        ]);

        $paginator = Report::query()
            ->when(!empty($validated['status']), fn ($q) => $q->where('status', $validated['status']))
            ->orderByRaw("CASE WHEN status = 'urgent_escalation' THEN 0 WHEN status = 'pending' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(25);

        return response()->json([
            'data' => $paginator->items(),
            'next_cursor' => $paginator->nextCursor()?->encode(),
        ]);
    }

    public function applyAction(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', 'in:hide_content,remove_content,dismiss_report,warn_user,suspend_user'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $report = Report::findOrFail($id);
        $actorId = $request->user()->id;

        DB::transaction(function () use ($report, $validated, $actorId) {
            $newReportStatus = $validated['action'] === 'dismiss_report' ? 'dismissed' : 'resolved';

            $report->forceFill([
                'status' => $newReportStatus,
                'reviewer_user_id' => $actorId,
                'reviewer_notes' => $validated['notes'] ?? null,
            ])->save();

            if ($validated['action'] === 'hide_content' || $validated['action'] === 'remove_content') {
                $targetStatus = $validated['action'] === 'hide_content' ? 'hidden' : 'removed';
                if ($report->target_type === 'post') {
                    Post::where('id', $report->target_id)->update(['status' => $targetStatus]);
                } elseif ($report->target_type === 'comment') {
                    Comment::where('id', $report->target_id)->update(['status' => $targetStatus]);
                }
            } elseif ($validated['action'] === 'suspend_user' && $report->target_type === 'user') {
                User::where('id', $report->target_id)->update(['status' => 'suspended']);
            }

            // Immutable audit log per PRD Section 8 & 17.
            DB::table('admin_audit_logs')->insert([
                'id' => (string) Str::uuid(),
                'actor_user_id' => $actorId,
                'action' => $validated['action'],
                'target_type' => $report->target_type,
                'target_id' => $report->target_id,
                'metadata_json' => json_encode([
                    'report_id' => $report->id,
                    'report_status' => $newReportStatus,
                    'notes' => $validated['notes'] ?? null,
                ]),
                'created_at' => now(),
            ]);
        });

        return response()->json($report->fresh());
    }

    public function auditLogs(): JsonResponse
    {
        $paginator = DB::table('admin_audit_logs')
            ->leftJoin('users as actor', 'admin_audit_logs.actor_user_id', '=', 'actor.id')
            ->select([
                'admin_audit_logs.id',
                'admin_audit_logs.action',
                'admin_audit_logs.target_type',
                'admin_audit_logs.target_id',
                'admin_audit_logs.metadata_json',
                'admin_audit_logs.created_at',
                'actor.username as actor_username',
            ])
            ->orderByDesc('admin_audit_logs.created_at')
            ->orderByDesc('admin_audit_logs.id')
            ->cursorPaginate(30);

        return response()->json([
            'data' => $paginator->items(),
            'next_cursor' => $paginator->nextCursor()?->encode(),
        ]);
    }
}
