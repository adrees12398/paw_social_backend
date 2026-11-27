<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function seedSpeciesTaxonomy(): void
    {
        DB::table('species_taxonomy')->insertOrIgnore([
            ['slug' => 'dog', 'name' => 'Dogs', 'category' => 'Mammals', 'is_active' => true, 'sort_order' => 1],
            ['slug' => 'cat', 'name' => 'Cats', 'category' => 'Mammals', 'is_active' => true, 'sort_order' => 2],
            ['slug' => 'bird', 'name' => 'Birds', 'category' => 'Birds', 'is_active' => true, 'sort_order' => 3],
            ['slug' => 'reptile', 'name' => 'Reptiles', 'category' => 'Reptiles', 'is_active' => true, 'sort_order' => 6],
        ]);
    }
}
