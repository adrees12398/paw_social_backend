<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $species = [
            ['slug' => 'dog', 'name' => 'Dog', 'category' => 'Companion', 'sort_order' => 1],
            ['slug' => 'cat', 'name' => 'Cat', 'category' => 'Companion', 'sort_order' => 2],
            ['slug' => 'bird', 'name' => 'Bird', 'category' => 'Avian', 'sort_order' => 3],
            ['slug' => 'rabbit', 'name' => 'Rabbit', 'category' => 'Small Mammal', 'sort_order' => 4],
            ['slug' => 'fish', 'name' => 'Fish', 'category' => 'Aquatic', 'sort_order' => 5],
            ['slug' => 'reptile', 'name' => 'Reptile', 'category' => 'Exotic', 'sort_order' => 6],
            ['slug' => 'horse', 'name' => 'Horse', 'category' => 'Equine', 'sort_order' => 7],
            ['slug' => 'small_pet', 'name' => 'Small Pet', 'category' => 'Small Mammal', 'sort_order' => 8],
            ['slug' => 'other', 'name' => 'Other', 'category' => 'All Species', 'sort_order' => 9],
        ];

        foreach ($species as $row) {
            DB::table('species_taxonomy')->updateOrInsert(
                ['slug' => $row['slug']],
                [
                    'name' => $row['name'],
                    'category' => $row['category'],
                    'is_active' => true,
                    'sort_order' => $row['sort_order'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        if (!filter_var(env('SEED_DEMO_DATA', false), FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $sarahId = $this->upsertUser(
            email: 'sarah@example.com',
            username: 'sunny_retriever',
            displayName: 'Sarah Jenkins',
            password: 'Password123',
            bio: 'Sharing golden adventures and rescue love.',
            region: 'Austin, TX',
            role: 'registered_user',
            visibility: 'public',
        );

        $marcusId = $this->upsertUser(
            email: 'marcus@example.com',
            username: 'marcus_sunbeam',
            displayName: 'Marcus Vance',
            password: 'Password123',
            bio: 'Cat dad, sunroom photographer & treat dispenser.',
            region: 'Seattle, WA',
            role: 'registered_user',
            visibility: 'public',
        );

        $chloeId = $this->upsertUser(
            email: 'chloe@example.com',
            username: 'chloe_hops',
            displayName: 'Chloe Bennet',
            password: 'Password123',
            bio: 'Garden clover hunter with Pip the Holland Lop.',
            region: 'Portland, OR',
            role: 'registered_user',
            visibility: 'public',
        );

        $leoId = $this->upsertUser(
            email: 'leo@example.com',
            username: 'leo_feathered',
            displayName: 'Leo Rivera',
            password: 'Password123',
            bio: 'Morning whistle concerts with Kiwi the Conure.',
            region: 'Denver, CO',
            role: 'registered_user',
            visibility: 'public',
        );

        $this->upsertUser(
            email: 'moderator@pawsocial.example',
            username: 'trust_moderator',
            displayName: 'Trust & Safety Moderator',
            password: 'ModeratorPass123!',
            bio: null,
            region: null,
            role: 'moderator',
            visibility: 'private',
        );

        if (DB::table('posts')->count() > 0) {
            return;
        }

        $sunnyId = $this->createPet($sarahId, 'Sunny', 'sunny_thegolden', 'dog', 'Golden Retriever', '2024-05-14', 'Boy', 'Chief stick connoisseur & wildflower sniffer.');
        $lunaId = $this->createPet($marcusId, 'Luna', 'luna_sunbeam', 'cat', 'Scottish Fold', '2023-03-22', 'Girl', 'Afternoon sunbeam recharge specialist.');
        $pipId = $this->createPet($chloeId, 'Pip', 'pip_cloverhop', 'rabbit', 'Holland Lop', '2024-02-11', 'Girl', 'Floppy ears and fresh timothy hay enthusiast.');
        $kiwiId = $this->createPet($leoId, 'Kiwi', 'kiwi_conure', 'bird', 'Sun Conure', '2022-08-05', 'Boy', 'Seed connoisseur & morning concert soloist.');

        DB::table('pet_milestones')->insert([
            [
                'id' => (string) Str::uuid(),
                'pet_id' => $sunnyId,
                'type' => 'Gotcha Day',
                'title' => 'Adopted into the pack',
                'event_date' => '2024-07-14',
                'notes' => 'Joined home at 8 weeks tiny and happy!',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $post1 = $this->createSeedPost(
            authorId: $sarahId,
            petId: $sunnyId,
            caption: 'Morning meadow run with fresh wildflowers and muddy paws! #GoldenRetriever #MeadowZoomies',
            contextTag: 'Sunny Meadow',
            sharesCount: 4,
            createdAt: now()->subHours(2),
            rgbTop: [248, 224, 165],
            rgbBottom: [195, 224, 166],
            label: 'Sunny - Meadow Run',
            hashtags: ['GoldenRetriever', 'MeadowZoomies'],
        );

        $post2 = $this->createSeedPost(
            authorId: $marcusId,
            petId: $lunaId,
            caption: 'Afternoon sunbeam recharge session on the windowsill. #SundaySunbasking #CatsOfPawSocial',
            contextTag: 'Cozy Sunroom',
            sharesCount: 2,
            createdAt: now()->subHours(4),
            rgbTop: [244, 214, 186],
            rgbBottom: [219, 179, 146],
            label: 'Luna - Sunbeam Nap',
            hashtags: ['SundaySunbasking', 'CatsOfPawSocial'],
        );

        $post3 = $this->createSeedPost(
            authorId: $chloeId,
            petId: $pipId,
            caption: 'Found the sweetest clover patch during our afternoon garden hopping adventure! #RescueGotchaDay',
            contextTag: 'Meadow Garden',
            sharesCount: 1,
            createdAt: now()->subHours(6),
            rgbTop: [216, 238, 200],
            rgbBottom: [162, 208, 145],
            label: 'Pip - Clover Garden',
            hashtags: ['RescueGotchaDay'],
        );

        $post4 = $this->createSeedPost(
            authorId: $leoId,
            petId: $kiwiId,
            caption: 'Practicing our whistle symphony before breakfast seeds! #AllSpeciesWelcome',
            contextTag: 'Perch Concert',
            sharesCount: 1,
            createdAt: now()->subHours(8),
            rgbTop: [204, 240, 224],
            rgbBottom: [152, 214, 188],
            label: 'Kiwi - Morning Song',
            hashtags: ['AllSpeciesWelcome'],
        );

        DB::table('likes')->insertOrIgnore([
            ['id' => (string) Str::uuid(), 'post_id' => $post1, 'user_id' => $marcusId, 'created_at' => now()->subMinutes(50)],
            ['id' => (string) Str::uuid(), 'post_id' => $post1, 'user_id' => $chloeId, 'created_at' => now()->subMinutes(40)],
            ['id' => (string) Str::uuid(), 'post_id' => $post2, 'user_id' => $sarahId, 'created_at' => now()->subMinutes(30)],
            ['id' => (string) Str::uuid(), 'post_id' => $post3, 'user_id' => $leoId, 'created_at' => now()->subMinutes(20)],
        ]);

        $c1 = (string) Str::uuid();
        $c2 = (string) Str::uuid();
        DB::table('comments')->insert([
            [
                'id' => $c1,
                'post_id' => $post1,
                'author_user_id' => $marcusId,
                'parent_comment_id' => null,
                'body' => 'Sunny looks so proud of those muddy paws! Sending virtual tennis balls!',
                'status' => 'published',
                'reaction_emoji' => '🐾',
                'likes_count' => 2,
                'is_edited' => false,
                'is_pinned' => true,
                'created_at' => now()->subMinutes(35),
                'updated_at' => now()->subMinutes(35),
            ],
            [
                'id' => $c2,
                'post_id' => $post1,
                'author_user_id' => $sarahId,
                'parent_comment_id' => $c1,
                'body' => 'He tried hiding three tennis balls under the porch right after!',
                'status' => 'published',
                'reaction_emoji' => '❤️',
                'likes_count' => 1,
                'is_edited' => false,
                'is_pinned' => false,
                'created_at' => now()->subMinutes(20),
                'updated_at' => now()->subMinutes(20),
            ],
        ]);

        DB::table('comment_likes')->insertOrIgnore([
            ['id' => (string) Str::uuid(), 'comment_id' => $c1, 'user_id' => $sarahId, 'reaction_emoji' => '🐾', 'created_at' => now()->subMinutes(30)],
            ['id' => (string) Str::uuid(), 'comment_id' => $c1, 'user_id' => $chloeId, 'reaction_emoji' => '❤️', 'created_at' => now()->subMinutes(25)],
            ['id' => (string) Str::uuid(), 'comment_id' => $c2, 'user_id' => $marcusId, 'reaction_emoji' => '❤️', 'created_at' => now()->subMinutes(15)],
        ]);

        DB::table('notifications')->insert([
            [
                'id' => (string) Str::uuid(),
                'recipient_user_id' => $sarahId,
                'actor_user_id' => $marcusId,
                'type' => 'comment',
                'entity_type' => 'post',
                'entity_id' => $post1,
                'read_at' => null,
                'created_at' => now()->subMinutes(35),
            ],
            [
                'id' => (string) Str::uuid(),
                'recipient_user_id' => $sarahId,
                'actor_user_id' => $chloeId,
                'type' => 'cheer',
                'entity_type' => 'post',
                'entity_id' => $post1,
                'read_at' => null,
                'created_at' => now()->subMinutes(40),
            ],
        ]);
    }

    private function upsertUser(
        string $email,
        string $username,
        string $displayName,
        string $password,
        ?string $bio,
        ?string $region,
        string $role,
        string $visibility,
    ): string {
        $existing = DB::table('users')->where('email', $email)->value('id');
        $id = $existing ?: (string) Str::uuid();

        DB::table('users')->updateOrInsert(
            ['email' => $email],
            [
                'id' => $id,
                'username' => $username,
                'display_name' => $displayName,
                'password' => Hash::make($password),
                'bio' => $bio,
                'region_label' => $region,
                'locale' => 'en-US',
                'visibility' => $visibility,
                'role' => $role,
                'status' => 'active',
                'birth_date' => '1995-05-10',
                'email_verified_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        return $id;
    }

    private function createPet(
        string $ownerId,
        string $name,
        string $handle,
        string $species,
        string $breed,
        string $birthDate,
        string $gender,
        string $bio,
    ): string {
        $id = (string) Str::uuid();
        DB::table('pets')->insert([
            'id' => $id,
            'owner_user_id' => $ownerId,
            'name' => $name,
            'handle' => $handle,
            'species_slug' => $species,
            'breed_text' => $breed,
            'birth_date' => $birthDate,
            'gender_optional' => $gender,
            'bio' => $bio,
            'visibility' => 'public',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function createSeedPost(
        string $authorId,
        string $petId,
        string $caption,
        string $contextTag,
        int $sharesCount,
        $createdAt,
        array $rgbTop,
        array $rgbBottom,
        string $label,
        array $hashtags,
    ): string {
        $postId = (string) Str::uuid();
        $mediaId = (string) Str::uuid();
        $objectKey = "uploads/seed/{$mediaId}.png";

        DB::table('posts')->insert([
            'id' => $postId,
            'author_user_id' => $authorId,
            'caption' => $caption,
            'visibility' => 'public',
            'status' => 'published',
            'context_tag' => $contextTag,
            'allow_cheers' => true,
            'shares_count' => $sharesCount,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        DB::table('post_pets')->insert([
            'post_id' => $postId,
            'pet_id' => $petId,
        ]);

        $pngBytes = $this->renderGradientPng($rgbTop, $rgbBottom, $label);
        Storage::disk('local')->put($objectKey, $pngBytes);

        DB::table('post_media')->insert([
            'id' => $mediaId,
            'post_id' => $postId,
            'owner_user_id' => $authorId,
            'object_key' => $objectKey,
            'media_type' => 'image',
            'mime_type' => 'image/png',
            'byte_size' => strlen($pngBytes),
            'processing_status' => 'ready',
            'exif_stripped_at' => $createdAt,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);

        foreach ($hashtags as $tag) {
            $norm = strtolower($tag);
            $existingTag = DB::table('hashtags')->where('normalized_tag', $norm)->value('id');
            $hashtagId = $existingTag ?: (string) Str::uuid();
            if ($existingTag === null) {
                DB::table('hashtags')->insert([
                    'id' => $hashtagId,
                    'normalized_tag' => $norm,
                    'display_tag' => $tag,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ]);
            }
            DB::table('post_hashtags')->insertOrIgnore([
                'post_id' => $postId,
                'hashtag_id' => $hashtagId,
            ]);
        }

        return $postId;
    }

    private function renderGradientPng(array $topRgb, array $bottomRgb, string $label): string
    {
        $w = 800;
        $h = 560;
        if (!function_exists('imagecreatetruecolor')) {
            return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        }

        $img = imagecreatetruecolor($w, $h);
        for ($y = 0; $y < $h; $y++) {
            $t = $y / ($h - 1);
            $r = (int) round($topRgb[0] * (1 - $t) + $bottomRgb[0] * $t);
            $g = (int) round($topRgb[1] * (1 - $t) + $bottomRgb[1] * $t);
            $b = (int) round($topRgb[2] * (1 - $t) + $bottomRgb[2] * $t);
            $color = imagecolorallocate($img, $r, $g, $b);
            imageline($img, 0, $y, $w - 1, $y, $color);
        }

        $badgeBg = imagecolorallocatealpha($img, 255, 255, 255, 40);
        imagefilledellipse($img, 400, 260, 210, 210, $badgeBg);
        $paw = imagecolorallocate($img, 232, 118, 43);
        imagefilledellipse($img, 400, 285, 76, 64, $paw);
        imagefilledellipse($img, 355, 228, 30, 36, $paw);
        imagefilledellipse($img, 388, 208, 30, 38, $paw);
        imagefilledellipse($img, 422, 208, 30, 38, $paw);
        imagefilledellipse($img, 452, 230, 30, 36, $paw);

        $textColor = imagecolorallocate($img, 55, 42, 34);
        imagestring($img, 5, (int) max(20, ($w - strlen($label) * 9) / 2), 400, $label, $textColor);

        ob_start();
        imagepng($img);
        $data = (string) ob_get_clean();
        imagedestroy($img);

        return $data;
    }
}
