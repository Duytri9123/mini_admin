<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * stories — ephemeral 24h media on the map (design 5.1 STORIES).
 *
 * Soft-deleted: stories can be removed by moderation (status='removed').
 * expires_at is set by StoryObserver (= created_at + 24h, task 2.3).
 *
 * Index strategy (design 5.2):
 *   - "(expires_at) partial WHERE status='active'": MySQL has no partial
 *     index, so we use a composite (status, expires_at) as the portable
 *     analog that lets the ExpireStories job (task 7.4) seek active stories
 *     whose expires_at has passed. On PostgreSQL we additionally create the
 *     true partial index.
 *   - (geohash6, status) for the story map.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()
                ->constrained('locations')->nullOnDelete();

            $table->string('media_url');
            $table->enum('media_type', ['image', 'video'])->default('image');

            $table->decimal('lat', 9, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('geohash6', 12)->nullable();

            $table->enum('status', ['active', 'expired', 'removed'])->default('active');
            $table->unsignedInteger('views_count')->default(0);
            $table->timestamp('expires_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // Expiry sweep + story map (design 5.2).
            $table->index(['status', 'expires_at']);
            $table->index(['geohash6', 'status']);
        });

        // PostgreSQL: add the true partial index from the design.
        if (Schema::getConnection()->getDriverName() === 'pgsql') {
            DB::statement(
                "CREATE INDEX stories_active_expires_at ON stories (expires_at) WHERE status = 'active'"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stories');
    }
};
