<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * locations — places that anchor posts/check-ins/stories/events (design 5.1).
 *
 * Spatial handling (design 5.2 / 4.4):
 *   - Primary fast path: B-Tree string columns geohash6 / geohash5 so the
 *     app works on any DB even without PostGIS / spatial extensions.
 *   - On MySQL (and PostgreSQL) we also add a real spatial POINT column `geom`
 *     (SRID 4326) plus a SPATIAL index for ST_Distance_Sphere / ST_DWithin.
 *     `geom` is guarded so the migration still runs on SQLite (tests).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->enum('category', ['food', 'cafe', 'event', 'nightlife', 'campus', 'other'])
                ->default('other');

            // Raw coordinates (always present, DB-agnostic).
            $table->decimal('lat', 9, 7);
            $table->decimal('lng', 10, 7);

            // App-layer geohash buckets (computed by LocationObserver, task 2.3).
            $table->string('geohash6', 12)->nullable();
            $table->string('geohash5', 12)->nullable();

            $table->foreignId('community_id')->nullable()
                ->constrained('communities')->nullOnDelete();
            $table->string('thumbnail_url')->nullable();
            $table->timestamps();

            // Index strategy (design 5.2): nearby + hot-area + filter by category.
            $table->index('geohash6');
            $table->index('geohash5');
            $table->index('category');
        });

        $this->addSpatialColumn();
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }

    /**
     * Add a real spatial POINT column + SPATIAL index where the driver
     * supports it (MySQL / MariaDB / PostgreSQL). Skipped on SQLite so the
     * test suite can run without spatial support.
     */
    private function addSpatialColumn(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            // SRID 4326 + NOT NULL is required for a SPATIAL index on MySQL 8.
            DB::statement('ALTER TABLE `locations` ADD `geom` POINT NOT NULL SRID 4326');
            DB::statement('ALTER TABLE `locations` ADD SPATIAL INDEX `locations_geom_spatialindex` (`geom`)');
        } elseif ($driver === 'pgsql') {
            // PostGIS: geography(Point,4326) + GiST index.
            DB::statement('ALTER TABLE locations ADD COLUMN geom geography(Point, 4326)');
            DB::statement('CREATE INDEX locations_geom_gist ON locations USING GIST (geom)');
        }
        // sqlite / others: rely on geohash6 / geohash5 B-Tree fast path only.
    }
};
