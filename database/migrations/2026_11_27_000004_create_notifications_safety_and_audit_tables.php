<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('actor_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 32); // cheer | follow | comment | system
            $table->string('entity_type', 32)->nullable();
            $table->uuid('entity_id')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['recipient_user_id', 'read_at', 'created_at']);
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('reporter_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('target_type', 24); // post | comment | user | pet
            $table->uuid('target_id');
            $table->string('reason', 64);
            $table->text('details')->nullable();
            $table->string('status', 32)->default('pending'); // pending | urgent_escalation | resolved | dismissed
            $table->foreignUuid('reviewer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reviewer_notes')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
        });

        Schema::create('blocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('blocker_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('blocked_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 80)->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->unique(['blocker_user_id', 'blocked_user_id']);
        });

        // Metadata-only AI usage log (avoids storing prompts/media by default per PRD Section 8).
        Schema::create('ai_history', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('pet_id')->nullable()->constrained('pets')->nullOnDelete();
            $table->string('feature', 48);
            $table->string('model_version', 64);
            $table->timestampTz('created_at')->useCurrent();
        });

        Schema::create('admin_audit_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('actor_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('action', 64);
            $table->string('target_type', 32);
            $table->uuid('target_id');
            $table->jsonb('metadata_json')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['actor_user_id', 'created_at']);
        });

        Schema::create('data_export_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('format', 24)->default('zip_json');
            $table->string('resolution', 24)->default('original');
            $table->string('status', 24)->default('queued'); // queued | processing | ready | expired
            $table->string('archive_key', 255)->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_export_requests');
        Schema::dropIfExists('admin_audit_logs');
        Schema::dropIfExists('ai_history');
        Schema::dropIfExists('blocks');
        Schema::dropIfExists('reports');
        Schema::dropIfExists('notifications');
    }
};
