<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Posts\Models\Post;
use Modules\Users\Models\User;
use Tests\TestCase;

class AdminModerationAuditTest extends TestCase
{
    public function test_only_staff_can_moderate_reports_and_actions_are_audited(): void
    {
        $member = User::create([
            'email' => 'member@example.com',
            'username' => 'member_one',
            'display_name' => 'Member',
            'password' => 'SecretPass1',
            'birth_date' => '1992-03-10',
            'role' => 'registered_user',
        ]);

        $moderator = User::create([
            'email' => 'mod@pawsocial.example',
            'username' => 'mod_trust',
            'display_name' => 'Safety Mod',
            'password' => 'SecretPass1',
            'birth_date' => '1988-07-20',
        ]);
        $moderator->forceFill(['role' => 'moderator'])->save();

        $post = Post::create([
            'author_user_id' => $member->id,
            'caption' => 'Flagged content',
            'visibility' => 'public',
            'status' => 'published',
        ]);

        $reportRes = $this->actingAs($member)->postJson('/api/v1/safety/reports', [
            'target_type' => 'post',
            'target_id' => $post->id,
            'reason' => 'animal_abuse_or_neglect',
            'details' => 'Needs urgent staff review.',
        ])->assertCreated();

        $reportRes->assertJsonPath('status', 'urgent_escalation');
        $reportId = $reportRes->json('id');

        // Regular member cannot access admin moderation endpoints.
        $this->actingAs($member)->getJson('/api/v1/admin/reports')->assertStatus(403);
        $this->actingAs($member)->postJson("/api/v1/admin/reports/{$reportId}/actions", [
            'action' => 'hide_content',
        ])->assertStatus(403);

        // Moderator resolves report and hides post with an immutable audit entry.
        $this->actingAs($moderator)
            ->postJson("/api/v1/admin/reports/{$reportId}/actions", [
                'action' => 'hide_content',
                'notes' => 'Hidden pending owner update.',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'resolved');

        $this->assertEquals('hidden', $post->fresh()->status);
        $this->assertEquals(
            1,
            DB::table('admin_audit_logs')
                ->where('actor_user_id', $moderator->id)
                ->where('action', 'hide_content')
                ->where('target_id', $post->id)
                ->count()
        );
    }
}
