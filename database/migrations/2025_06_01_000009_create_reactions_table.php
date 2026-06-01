<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * reactions — polymorphic reactions on posts / stories / comments (design 5.1).
 *
 * Index strategy (design 5.2):
 *   - UNIQUE (user_id, reactable_type, reactable_id): one reaction per user
 *     per target (a user may change type but not react twice). Enforces
 *     Requirement 5.x "1 reaction/user/target".
 *   - (reactable_type, reactable_id) for counting reactions on a target.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            // Polymorphic target. morphs() would name columns reactable_*; we
            // declare explicitly to control the index layout below.
            $table->string('reactable_type');
            $table->unsignedBigInteger('reactable_id');

            $table->enum('type', ['like', 'love', 'fire', 'wow'])->default('like');
            $table->timestamps();

            // One reaction per user per target (anti double-react).
            $table->unique(['user_id', 'reactable_type', 'reactable_id'], 'reactions_user_target_unique');
            // Counting / listing reactions for a target.
            $table->index(['reactable_type', 'reactable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reactions');
    }
};
