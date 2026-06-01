<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * checkins — a user "I'm here" event that drives the heatmap (design 5.1).
 *
 * Index strategy (design 5.2):
 *   - (geohash6, created_at) for heatmap aggregation over recent activity
 *   - (user_id, created_at)  for "my check-in history"
 *   - (location_id, created_at) for per-place activity
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('event_id')->nullable()
                ->constrained('events')->nullOnDelete();

            $table->decimal('lat', 9, 7);
            $table->decimal('lng', 10, 7);
            $table->string('geohash6', 12)->nullable();
            $table->decimal('accuracy_m', 8, 2)->nullable();

            $table->timestamps();

            $table->index(['geohash6', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['location_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkins');
    }
};
