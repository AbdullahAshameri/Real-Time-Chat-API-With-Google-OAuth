<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('google_id')->nullable()->unique();
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->index(['deleted_at', 'created_at', 'id']);
            $table->index(['user_id', 'deleted_at', 'created_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'deleted_at', 'created_at', 'id']);
            $table->dropIndex(['deleted_at', 'created_at', 'id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_id']);
            $table->dropColumn('google_id');
        });
    }
};
