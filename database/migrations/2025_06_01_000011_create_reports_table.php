<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * reports — moderation queue entries for flagged content (design 10.2).
 *
 * Polymorphic `reportable` targets a post / story / comment. The moderation
 * flow (task 9.3) creates a report with status='open', then a moderator
 * resolves it (hide/remove the content + records who/when).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            // Who filed the report.
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();

            // Polymorphic target (post | story | comment).
            $table->string('reportable_type');
            $table->unsignedBigInteger('reportable_id');

            $table->string('reason');
            $table->text('details')->nullable();
            $table->enum('status', ['open', 'reviewing', 'resolved', 'dismissed'])->default('open');

            // Resolution audit trail.
            $table->foreignId('resolved_by')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution')->nullable();

            $table->timestamps();

            // Moderation queue: list open reports oldest-first; group by target.
            $table->index(['status', 'created_at']);
            $table->index(['reportable_type', 'reportable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
