<?php

namespace Tests\Feature;

use Modules\Users\Models\User;
use Tests\TestCase;

class AuthAndPetsTest extends TestCase
{
    public function test_underage_registration_is_rejected_and_adult_succeeds(): void
    {
        $underage = $this->postJson('/api/v1/auth/register', [
            'display_name' => 'Young User',
            'username' => 'young_user',
            'email' => 'young@example.com',
            'password' => 'SecretPass1',
            'birth_date' => now()->subYears(10)->toDateString(),
            'accepted_terms' => true,
        ]);

        $underage->assertStatus(422)->assertJson(['code' => 'underage_guardian']);

        $valid = $this->postJson('/api/v1/auth/register', [
            'display_name' => 'Sarah Mitchell',
            'username' => 'Sarah_SunnyPaws',
            'email' => 'SARAH@EXAMPLE.COM',
            'password' => 'SecretPass1',
            'birth_date' => '1994-05-15',
            'accepted_terms' => true,
        ]);

        $valid->assertCreated()
            ->assertJsonStructure(['access_token', 'user' => ['id', 'email', 'username', 'display_name']])
            ->assertJsonPath('user.email', 'sarah@example.com')
            ->assertJsonPath('user.username', 'sarah_sunnypaws');
    }

    public function test_private_pet_profile_returns_forbidden_for_other_users_and_owner_can_edit(): void
    {
        $this->seedSpeciesTaxonomy();

        $owner = User::create([
            'email' => 'owner@example.com',
            'username' => 'owner_pack',
            'display_name' => 'Owner',
            'password' => 'SecretPass1',
            'birth_date' => '1992-01-01',
        ]);
        $stranger = User::create([
            'email' => 'stranger@example.com',
            'username' => 'stranger_pack',
            'display_name' => 'Stranger',
            'password' => 'SecretPass1',
            'birth_date' => '1991-01-01',
        ]);

        $petResponse = $this->actingAs($owner)->postJson('/api/v1/pets', [
            'name' => 'Cleo',
            'species_slug' => 'cat',
            'visibility' => 'private',
        ]);

        $petResponse->assertCreated();
        $petId = $petResponse->json('id');

        $this->actingAs($stranger)
            ->getJson("/api/v1/pets/{$petId}")
            ->assertStatus(403)
            ->assertJson(['code' => 'forbidden']);

        $this->actingAs($owner)
            ->getJson("/api/v1/pets/{$petId}")
            ->assertOk()
            ->assertJsonPath('name', 'Cleo');

        $this->actingAs($stranger)
            ->patchJson("/api/v1/pets/{$petId}", ['name' => 'Hacked'])
            ->assertStatus(403);
    }
}
