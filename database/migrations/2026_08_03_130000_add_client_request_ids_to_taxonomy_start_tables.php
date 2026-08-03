<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxonomy_mock_attempts', function (Blueprint $table) {
            $table->uuid('client_request_id')->nullable()->unique()->after('user_id');
            $table->index(['user_id', 'taxonomy_mock_id', 'status', 'id'], 'tma_user_mock_status_id_idx');
        });

        Schema::table('taxonomy_practice_sessions', function (Blueprint $table) {
            $table->uuid('client_request_id')->nullable()->unique()->after('user_id');
            $table->index(
                ['user_id', 'mode', 'status', 'taxonomy_master_topic_id', 'taxonomy_subject_id', 'id'],
                'tps_user_mode_status_scope_idx'
            );
        });
    }

    public function down(): void
    {
        Schema::table('taxonomy_practice_sessions', function (Blueprint $table) {
            $table->dropIndex('tps_user_mode_status_scope_idx');
            $table->dropUnique(['client_request_id']);
            $table->dropColumn('client_request_id');
        });

        Schema::table('taxonomy_mock_attempts', function (Blueprint $table) {
            $table->dropIndex('tma_user_mock_status_id_idx');
            $table->dropUnique(['client_request_id']);
            $table->dropColumn('client_request_id');
        });
    }
};
