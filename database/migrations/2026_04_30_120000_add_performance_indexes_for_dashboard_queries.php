<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxonomy_mock_attempts', function (Blueprint $table) {
            $table->index(['user_id', 'status', 'submitted_at'], 'tma_user_status_submitted_idx');
            $table->index(['user_id', 'created_at'], 'tma_user_created_idx');
        });

        Schema::table('taxonomy_practice_sessions', function (Blueprint $table) {
            $table->index(['user_id', 'mode', 'status', 'taxonomy_master_topic_id'], 'tps_user_mode_status_master_idx');
            $table->index(['user_id', 'created_at'], 'tps_user_created_idx');
        });

        Schema::table('taxonomy_questions', function (Blueprint $table) {
            $table->index(['taxonomy_category_topic_id', 'is_active'], 'tq_category_active_idx');
        });

        Schema::table('taxonomy_category_topics', function (Blueprint $table) {
            $table->index(['taxonomy_master_topic_id', 'is_active'], 'tct_master_active_idx');
        });

        Schema::table('taxonomy_subjects', function (Blueprint $table) {
            $table->index(['taxonomy_exam_id', 'is_active', 'name'], 'ts_exam_active_name_idx');
        });

        Schema::table('app_notifications', function (Blueprint $table) {
            $table->index(['user_id', 'created_at'], 'app_notifications_user_created_idx');
            $table->index(['user_id', 'is_read', 'created_at'], 'app_notifications_user_read_created_idx');
        });

        Schema::table('taxonomy_user_category_global_weaknesses', function (Blueprint $table) {
            $table->index(['user_id', 'taxonomy_category_topic_id'], 'tucgw_user_category_idx');
            $table->index(['user_id', 'final_rank'], 'tucgw_user_final_rank_idx');
        });

        Schema::table('taxonomy_user_master_topic_weaknesses', function (Blueprint $table) {
            $table->index(['user_id', 'taxonomy_subject_id', 'weakness_index'], 'tumtw_user_subject_weakness_idx');
            $table->index(['user_id', 'taxonomy_master_topic_id'], 'tumtw_user_master_idx');
        });

        Schema::table('taxonomy_revision_items', function (Blueprint $table) {
            $table->index(['user_id', 'status', 'due_at'], 'tri_user_status_due_idx');
        });
    }

    public function down(): void
    {
        Schema::table('taxonomy_revision_items', function (Blueprint $table) {
            $table->dropIndex('tri_user_status_due_idx');
        });

        Schema::table('taxonomy_user_master_topic_weaknesses', function (Blueprint $table) {
            $table->dropIndex('tumtw_user_subject_weakness_idx');
            $table->dropIndex('tumtw_user_master_idx');
        });

        Schema::table('taxonomy_user_category_global_weaknesses', function (Blueprint $table) {
            $table->dropIndex('tucgw_user_category_idx');
            $table->dropIndex('tucgw_user_final_rank_idx');
        });

        Schema::table('app_notifications', function (Blueprint $table) {
            $table->dropIndex('app_notifications_user_created_idx');
            $table->dropIndex('app_notifications_user_read_created_idx');
        });

        Schema::table('taxonomy_subjects', function (Blueprint $table) {
            $table->dropIndex('ts_exam_active_name_idx');
        });

        Schema::table('taxonomy_category_topics', function (Blueprint $table) {
            $table->dropIndex('tct_master_active_idx');
        });

        Schema::table('taxonomy_questions', function (Blueprint $table) {
            $table->dropIndex('tq_category_active_idx');
        });

        Schema::table('taxonomy_practice_sessions', function (Blueprint $table) {
            $table->dropIndex('tps_user_mode_status_master_idx');
            $table->dropIndex('tps_user_created_idx');
        });

        Schema::table('taxonomy_mock_attempts', function (Blueprint $table) {
            $table->dropIndex('tma_user_status_submitted_idx');
            $table->dropIndex('tma_user_created_idx');
        });
    }
};
