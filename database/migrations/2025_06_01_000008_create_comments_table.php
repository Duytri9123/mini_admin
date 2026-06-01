<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * comments — threaded comments on posts (design 5.1 COMMENTS).
 *
 * Soft-deleted (moderated content). `parent_id` self-references for threading;
 * a NULL parent_id is a top-level comment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('post_id')->constrained('posts')->cascadeOnDelete();
            // Self-referencing thread parent (nullable = top-level comment).
            $table->foreignId('parent_id')->nullable()
                ->constrained('comments')->cascadeOnDelete();

            $table->text('content');
            $table->enum('status', ['active', 'hidden', 'removed'])->default('active');

            $table->timestamps();
            $table->softDeletes();

            $table->index(['post_id', 'created_at']);
            $table->index('parent_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('comments');
    }
};
