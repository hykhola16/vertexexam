<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxonomy_mock_attempt_answers', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(0)->after('was_revisited');
            $table->uuid('last_operation_id')->nullable()->after('version');
            $table->unique('last_operation_id', 'tmaa_last_operation_id_unique');
        });

        Schema::table('taxonomy_practice_session_questions', function (Blueprint $table) {
            $table->unsignedInteger('version')->default(0)->after('time_spent_seconds');
            $table->uuid('last_operation_id')->nullable()->after('version');
            $table->unique('last_operation_id', 'tpsq_last_operation_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('taxonomy_practice_session_questions', function (Blueprint $table) {
            $table->dropUnique('tpsq_last_operation_id_unique');
            $table->dropColumn(['version', 'last_operation_id']);
        });

        Schema::table('taxonomy_mock_attempt_answers', function (Blueprint $table) {
            $table->dropUnique('tmaa_last_operation_id_unique');
            $table->dropColumn(['version', 'last_operation_id']);
        });
    }
};
