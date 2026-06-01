<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * notifications — per-user inbox (design 5.1 NOTIFICATIONS).
 *
 * Custom table (not Laravel's default notifications table) to match the
 * design's geohash-aware schema. Index strategy (design 5.2):
 * (user_id, is_read, created_at) powers the inbox "unread first / recent".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            // Recipient.
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('type', ['hot_area', 'friend_checkin', 'nearby_event', 'trending']);
            $table->json('data')->nullable();
            $table->string('geohash6', 12)->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamps();

            // Inbox query (design 5.2).
            $table->index(['user_id', 'is_read', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
