<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Add the users.community_id -> communities.id foreign key.
 *
 * The default users migration (0001_01_01_000000) runs before the
 * communities table is created, so the FK is attached here once both
 * tables exist. The column itself was declared in the users migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        // SQLite cannot add a foreign key to an existing table; the column
        // alone is sufficient for the test suite there.
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('community_id')
                ->references('id')->on('communities')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['community_id']);
        });
    }
};
