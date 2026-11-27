<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Media\Jobs\CleanupPostMediaJob;
use Modules\Pets\Models\Pet;
use Modules\Users\Models\User;
use Tests\TestCase;

class PostsPrivacyAndSafetyTest extends TestCase
{
    public function test_post_deletion_dispatches_media_cleanup_and_follow_is_idempotent(): void
    {
        Bus::fake();
        $this->seedSpeciesTaxonomy();

        $alice = User::create([
            'email' => 'alice@example.com',
            'username' => 'alice_paws',
            'display_name' => 'Alice',
            'password' => 'SecretPass1',
            'birth_date' => '1995-02-02',
        ]);
        $bob = User::create([
            'email' => 'bob@example.com',
            'username' => 'bob_paws',
            'display_name' => 'Bob',
            'password' => 'SecretPass1',
            'birth_date' => '1993-04-04',
        ]);

        $pet = Pet::create([
            'owner_user_id' => $alice->id,
            'name' => 'Sunny',
            'species_slug' => 'dog',
            'visibility' => 'public',
        ]);

        // Duplicate follow attempts create only one row.
        $this->actingAs($bob)->postJson('/api/v1/follows', [
            'target_type' => 'pet',
            'target_id' => $pet->id,
        ])->assertCreated();

        $this->actingAs($bob)->postJson('/api/v1/follows', [
            'target_type' => 'pet',
            'target_id' => $pet->id,
        ])->assertCreated();

        $this->assertEquals(
            1,
            DB::table('follows')
                ->where('follower_user_id', $bob->id)
                ->where('target_type', 'pet')
                ->where('target_id', $pet->id)
                ->count()
        );

        // Stranger cannot link Alice's pet.
        $this->actingAs($bob)->postJson('/api/v1/posts', [
            'caption' => 'Trying to hijack pet',
            'pet_ids' => [$pet->id],
        ])->assertStatus(403);

        // Owner publishes post and deletes it -> dispatches media cleanup job.
        $postRes = $this->actingAs($alice)->postJson('/api/v1/posts', [
            'caption' => 'Golden hour walk #GoldenHour',
            'pet_ids' => [$pet->id],
            'hashtags' => ['GoldenHour'],
        ])->assertCreated();

        $postId = $postRes->json('id');

        $this->actingAs($alice)->deleteJson("/api/v1/posts/{$postId}")->assertOk();
        Bus::assertDispatched(CleanupPostMediaJob::class, fn ($job) => $job->postId === $postId);
    }

    public function test_blocking_hides_blocked_users_posts_from_feed_and_removes_follow(): void
    {
        $this->seedSpeciesTaxonomy();

        $viewer = User::create([
            'email' => 'viewer@example.com',
            'username' => 'viewer_pack',
            'display_name' => 'Viewer',
            'password' => 'SecretPass1',
            'birth_date' => '1990-01-01',
        ]);
        $author = User::create([
            'email' => 'author@example.com',
            'username' => 'author_pack',
            'display_name' => 'Author',
            'password' => 'SecretPass1',
            'birth_date' => '1990-01-01',
        ]);

        $postRes = $this->actingAs($author)->postJson('/api/v1/posts', [
            'caption' => 'Public meadow moment',
        ])->assertCreated();

        $this->actingAs($viewer)->postJson('/api/v1/follows', [
            'target_type' => 'user',
            'target_id' => $author->id,
        ])->assertCreated();

        $this->actingAs($viewer)->postJson('/api/v1/safety/blocks', [
            'blocked_user_id' => $author->id,
            'reason' => 'spam',
        ])->assertCreated();

        $this->assertEquals(
            0,
            DB::table('follows')
                ->where('follower_user_id', $viewer->id)
                ->where('target_id', $author->id)
                ->count()
        );

        $feed = $this->actingAs($viewer)->getJson('/api/v1/feed')->assertOk();
        $ids = collect($feed->json('data'))->pluck('id')->all();
        $this->assertNotContains($postRes->json('id'), $ids);
    }
}
