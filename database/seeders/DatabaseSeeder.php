<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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

        $ownerId = (string) Str::uuid();
        DB::table('users')->updateOrInsert(
            ['email' => 'sarah@example.com'],
            [
                'id' => $ownerId,
                'username' => 'sunny_retriever',
                'display_name' => 'Sarah & Sunny',
                'password' => Hash::make('Password123'),
                'bio' => 'Sharing golden adventures and rescue love.',
                'locale' => 'en-US',
                'visibility' => 'public',
                'role' => 'registered_user',
                'status' => 'active',
                'birth_date' => '1996-05-10',
                'email_verified_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        DB::table('users')->updateOrInsert(
            ['email' => 'moderator@pawsocial.example'],
            [
                'id' => (string) Str::uuid(),
                'username' => 'trust_moderator',
                'display_name' => 'Trust & Safety Moderator',
                'password' => Hash::make('ModeratorPass123!'),
                'locale' => 'en-US',
                'visibility' => 'private',
                'role' => 'moderator',
                'status' => 'active',
                'birth_date' => '1990-01-15',
                'email_verified_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }
}
