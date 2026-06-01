<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // Public handle — unique, used for @mentions and profile URLs.
            $table->string('username')->nullable()->unique();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->rememberToken();

            // --- realtime-local-social profile fields (design 5.1 USERS) ---
            $table->string('display_name')->nullable();
            $table->string('avatar_url')->nullable();
            // RBAC fast-path flag; canonical roles live in spatie tables (task 3.1).
            $table->enum('role', ['user', 'moderator', 'admin'])->default('user');
            $table->enum('status', ['active', 'suspended', 'banned'])->default('active');

            // Last known position (app-layer geohash6 computed by observer, task 2.3).
            $table->decimal('last_lat', 9, 7)->nullable();
            $table->decimal('last_lng', 10, 7)->nullable();
            $table->string('last_geohash6', 12)->nullable();
            $table->timestamp('last_active_at')->nullable();

            // Campus / neighborhood the user belongs to (FK added after communities exists).
            $table->unsignedBigInteger('community_id')->nullable();

            // Push notification token (Firebase FCM).
            $table->string('fcm_token')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index('last_geohash6');
            $table->index('community_id');
            $table->index('status');
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
