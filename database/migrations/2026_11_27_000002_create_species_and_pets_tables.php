<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Extensible species taxonomy per PRD Section 8 (never hard-code only cats and dogs).
        Schema::create('species_taxonomy', function (Blueprint $table) {
            $table->string('slug', 40)->primary();
            $table->string('name', 80);
            $table->string('category', 60);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestampsTz();
        });

        Schema::create('pets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('handle', 48)->nullable()->unique();
            $table->string('species_slug', 40);
            $table->foreign('species_slug')->references('slug')->on('species_taxonomy');
            $table->string('breed_text', 100)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('gender_optional', 24)->nullable();
            $table->string('bio', 250)->nullable();
            $table->string('avatar_key', 255)->nullable();
            $table->string('visibility', 24)->default('public'); // public | followers_only | private
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['owner_user_id', 'visibility']);
            $table->index('species_slug');
        });

        Schema::create('pet_media', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('pet_id')->constrained('pets')->cascadeOnDelete();
            $table->string('object_key', 255);
            $table->string('media_type', 24)->default('image');
            $table->jsonb('dimensions_json')->nullable();
            $table->jsonb('metadata_json')->nullable();
            $table->timestampsTz();
        });

        Schema::create('pet_milestones', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('pet_id')->constrained('pets')->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('title', 120);
            $table->date('event_date');
            $table->string('media_key', 255)->nullable();
            $table->string('notes', 400)->nullable();
            $table->timestampsTz();

            $table->index(['pet_id', 'event_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pet_milestones');
        Schema::dropIfExists('pet_media');
        Schema::dropIfExists('pets');
        Schema::dropIfExists('species_taxonomy');
    }
};
