<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('author_user_id')->constrained('users')->cascadeOnDelete();
            $table->text('caption')->nullable();
            $table->string('visibility', 24)->default('public'); // public | followers_only | private
            $table->string('status', 24)->default('published'); // pending | published | hidden | removed | appealed
            $table->string('context_tag', 100)->nullable();
            $table->boolean('allow_cheers')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['author_user_id', 'created_at']);
            $table->index(['status', 'visibility', 'created_at']);
        });

        Schema::create('post_pets', function (Blueprint $table) {
            $table->foreignUuid('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignUuid('pet_id')->constrained('pets')->cascadeOnDelete();
            $table->primary(['post_id', 'pet_id']);
        });

        Schema::create('post_media', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('post_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->foreignUuid('owner_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('object_key', 255);
            $table->string('thumbnail_key', 255)->nullable();
            $table->string('media_type', 24)->default('image');
            $table->string('mime_type', 64);
            $table->unsignedBigInteger('byte_size');
            $table->jsonb('dimensions_json')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('processing_status', 24)->default('pending'); // pending | processing | ready | failed
            $table->timestampTz('exif_stripped_at')->nullable();
            $table->timestampsTz();

            $table->index(['post_id', 'processing_status']);
        });

        Schema::create('comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignUuid('author_user_id')->constrained('users')->cascadeOnDelete();
            $table->uuid('parent_comment_id')->nullable();
            $table->text('body');
            $table->string('status', 24)->default('published');
            $table->timestampsTz();

            $table->index(['post_id', 'created_at']);
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->foreign('parent_comment_id')->references('id')->on('comments')->nullOnDelete();
        });

        Schema::create('likes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['post_id', 'user_id']);
        });

        Schema::create('follows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('follower_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('target_type', 16); // user | pet
            $table->uuid('target_id');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['follower_user_id', 'target_type', 'target_id']);
            $table->index(['target_type', 'target_id']);
        });

        Schema::create('hashtags', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('normalized_tag', 64)->unique();
            $table->string('display_tag', 64);
            $table->timestampsTz();
        });

        Schema::create('post_hashtags', function (Blueprint $table) {
            $table->foreignUuid('post_id')->constrained('posts')->cascadeOnDelete();
            $table->foreignUuid('hashtag_id')->constrained('hashtags')->cascadeOnDelete();
            $table->primary(['post_id', 'hashtag_id']);
        });

        Schema::create('saved_posts', function (Blueprint $table) {
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('post_id')->constrained('posts')->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();
            $table->primary(['user_id', 'post_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_posts');
        Schema::dropIfExists('post_hashtags');
        Schema::dropIfExists('hashtags');
        Schema::dropIfExists('follows');
        Schema::dropIfExists('likes');
        Schema::dropIfExists('comments');
        Schema::dropIfExists('post_media');
        Schema::dropIfExists('post_pets');
        Schema::dropIfExists('posts');
    }
};
