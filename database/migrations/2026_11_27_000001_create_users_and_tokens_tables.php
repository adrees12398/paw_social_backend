<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('email', 255)->unique();
            $table->string('username', 32)->unique();
            $table->string('display_name', 60);
            $table->string('password');
            $table->string('avatar_key', 255)->nullable();
            $table->string('bio', 300)->nullable();
            $table->string('region_label', 100)->nullable();
            $table->string('locale', 16)->default('en-US');
            $table->string('visibility', 24)->default('public'); // public | mutual | private
            $table->string('role', 24)->default('registered_user'); // registered_user | moderator | admin
            $table->string('status', 24)->default('active'); // active | paused | suspended | pending_deletion
            $table->date('birth_date');
            $table->timestampTz('email_verified_at')->nullable();
            $table->timestampTz('deletion_scheduled_at')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->uuidMorphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestampTz('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('users');
    }
};
