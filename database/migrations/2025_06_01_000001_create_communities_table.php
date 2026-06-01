<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * communities — campus / neighborhood groups (design 5.1 ER Diagram).
 *
 * Created before `users` and `locations` because both reference
 * `community_id`. Geohash5 is the app-layer fast path (computed by an
 * observer in task 2.3); center_lat/center_lng keep raw coordinates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('communities', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->enum('type', ['campus', 'neighborhood'])->default('campus');
            $table->decimal('center_lat', 9, 7)->nullable();
            $table->decimal('center_lng', 10, 7)->nullable();
            $table->string('geohash5', 12)->nullable();
            $table->decimal('radius_m', 10, 2)->nullable();
            $table->string('banner_url')->nullable();
            $table->timestamps();

            // Spatial fast path: lookup a community by its coarse geohash cell.
            $table->index('geohash5');
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('communities');
    }
};
