<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * posts — user content tied to a location / community (design 5.1 POSTS).
 *
 * Soft-deleted because posts are moderated content (design 8 / task 2.2).
 * Index strategy (design 5.2):
 *   - composite (geohash6, created_at) for area local-feed (scanned DESC)
 *   - (community_id, created_at) for community feed
 *   - (location_id, created_at) for place feed
 *
 * Note: MySQL 8 scans a B-Tree index backwards efficiently, so a plain
 * composite index serves the "created_at DESC" feed query. A true descending
 * key part is a MySQL-8-only optimization and is intentionally not used here
 * to keep the schema portable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()
                ->constrained('locations')->nullOnDelete();
            $table->foreignId('community_id')->nullable()
                ->constrained('communities')->nullOnDelete();

            $table->enum('type', ['checkin', 'review', 'video', 'meme', 'text'])->default('text');
            $table->text('content')->nullable();
            $table->json('media')->nullable();

            // App-layer geohash + raw coords (computed by PostObserver, task 2.3).
            $table->string('geohash6', 12)->nullable();
            $table->decimal('lat', 9, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();

            $table->enum('status', ['active', 'hidden', 'removed'])->default('active');
            $table->unsignedInteger('reactions_count')->default(0);
            $table->unsignedInteger('comments_count')->default(0);

            $table->timestamps();
            $table->softDeletes();

            // Feed indexes (design 5.2).
            $table->index(['geohash6', 'created_at']);
            $table->index(['community_id', 'created_at']);
            $table->index(['location_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posts');
    }
};
