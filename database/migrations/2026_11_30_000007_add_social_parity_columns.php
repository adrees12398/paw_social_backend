<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('firebase_uid', 128)->nullable()->unique()->after('id');
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->unsignedInteger('shares_count')->default(0)->after('allow_cheers');
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->string('reaction_emoji', 16)->nullable()->after('status');
            $table->unsignedInteger('likes_count')->default(0)->after('reaction_emoji');
            $table->boolean('is_edited')->default(false)->after('likes_count');
            $table->boolean('is_pinned')->default(false)->after('is_edited');
        });

        Schema::create('comment_likes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('comment_id')->constrained('comments')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reaction_emoji', 16)->default('❤️');
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['comment_id', 'user_id']);
            $table->index(['comment_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comment_likes');

        Schema::table('comments', function (Blueprint $table) {
            $table->dropColumn(['reaction_emoji', 'likes_count', 'is_edited', 'is_pinned']);
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('shares_count');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['firebase_uid']);
            $table->dropColumn('firebase_uid');
        });
    }
};
