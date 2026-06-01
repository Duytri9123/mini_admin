<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone')->nullable()->unique()->after('username');
            $table->timestamp('phone_verified_at')->nullable()->after('phone');
            $table->unsignedTinyInteger('age')->nullable()->after('display_name');
            $table->enum('gender', ['male', 'female', 'other', 'prefer_not_to_say'])
                ->nullable()
                ->after('age');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropColumn(['phone', 'phone_verified_at', 'age', 'gender']);
        });
    }
};
