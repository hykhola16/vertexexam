<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('taxonomy_practice_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained(table: 'users', indexName: 'tps_user_fk')->cascadeOnDelete();
            $table->foreignId('taxonomy_exam_id')->constrained(table: 'taxonomy_exams', indexName: 'tps_exam_fk')->cascadeOnDelete();
            $table->foreignId('taxonomy_subject_id')->nullable()->constrained(table: 'taxonomy_subjects', indexName: 'tps_subject_fk')->nullOnDelete();
            $table->foreignId('taxonomy_master_topic_id')->nullable()->constrained(table: 'taxonomy_master_topics', indexName: 'tps_master_fk')->nullOnDelete();
            $table->string('mode');
            $table->string('difficulty')->nullable();
            $table->string('status')->default('in_progress');
            $table->integer('question_count')->default(0);
            $table->integer('answered_count')->default(0);
            $table->integer('correct_count')->default(0);
            $table->integer('wrong_count')->default(0);
            $table->integer('skipped_count')->default(0);
            $table->integer('time_spent_seconds')->default(0);
            $table->boolean('timed')->default(false);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('taxonomy_practice_session_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taxonomy_practice_session_id')->constrained(table: 'taxonomy_practice_sessions', indexName: 'tpsq_session_fk')->cascadeOnDelete();
            $table->foreignId('taxonomy_question_id')->constrained(table: 'taxonomy_questions', indexName: 'tpsq_question_fk')->cascadeOnDelete();
            $table->string('selected_option_key', 12)->nullable();
            $table->boolean('is_correct')->nullable();
            $table->boolean('is_bookmarked')->default(false);
            $table->boolean('is_skipped')->default(false);
            $table->integer('time_spent_seconds')->default(0);
            $table->unsignedInteger('position')->default(1);
            $table->timestamps();
            $table->unique(['taxonomy_practice_session_id', 'taxonomy_question_id'], 'tpsq_session_question_unique');
        });

        Schema::create('taxonomy_mock_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taxonomy_mock_id')->constrained(table: 'taxonomy_mocks', indexName: 'tma_mock_fk')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained(table: 'users', indexName: 'tma_user_fk')->cascadeOnDelete();
            $table->string('status')->default('in_progress');
            $table->integer('score')->default(0);
            $table->decimal('accuracy', 5, 2)->default(0);
            $table->integer('correct_count')->default(0);
            $table->integer('wrong_count')->default(0);
            $table->integer('skipped_count')->default(0);
            $table->integer('time_spent_seconds')->default(0);
            $table->integer('percentile')->nullable();
            $table->integer('rank')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->integer('total_paused_seconds')->default(0);
            $table->integer('violation_count')->default(0);
            $table->json('analysis')->nullable();
            $table->timestamps();
        });

        Schema::create('taxonomy_mock_attempt_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taxonomy_mock_attempt_id')->constrained(table: 'taxonomy_mock_attempts', indexName: 'tmaa_attempt_fk')->cascadeOnDelete();
            $table->foreignId('taxonomy_question_id')->constrained(table: 'taxonomy_questions', indexName: 'tmaa_question_fk')->cascadeOnDelete();
            $table->string('selected_option_key', 12)->nullable();
            $table->boolean('is_correct')->nullable();
            $table->boolean('is_marked_for_review')->default(false);
            $table->boolean('is_bookmarked')->default(false);
            $table->integer('time_spent_seconds')->default(0);
            $table->integer('option_switch_count')->default(0);
            $table->boolean('final_answer_changed')->default(false);
            $table->boolean('changed_answer_corrected')->default(false);
            $table->boolean('was_revisited')->default(false);
            $table->unsignedInteger('position')->default(1);
            $table->timestamps();
            $table->unique(['taxonomy_mock_attempt_id', 'taxonomy_question_id'], 'tmaa_attempt_question_unique');
        });

        Schema::create('taxonomy_revision_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained(table: 'users', indexName: 'tri_user_fk')->cascadeOnDelete();
            $table->foreignId('taxonomy_question_id')->constrained(table: 'taxonomy_questions', indexName: 'tri_question_fk')->cascadeOnDelete();
            $table->string('source')->default('wrong_question');
            $table->string('status')->default('due');
            $table->integer('strength_score')->default(0);
            $table->timestamp('due_at')->nullable();
            $table->timestamp('last_reviewed_at')->nullable();
            $table->integer('next_interval_days')->default(1);
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'taxonomy_question_id', 'source'], 'tri_user_question_source_unique');
        });

        Schema::create('taxonomy_bookmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained(table: 'users', indexName: 'tb_user_fk')->cascadeOnDelete();
            $table->foreignId('taxonomy_question_id')->constrained(table: 'taxonomy_questions', indexName: 'tb_question_fk')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'taxonomy_question_id'], 'tb_user_question_unique');
        });

        Schema::create('taxonomy_category_performances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained(table: 'users', indexName: 'tcp_user_fk')->cascadeOnDelete();
            $table->foreignId('taxonomy_category_topic_id')->constrained(table: 'taxonomy_category_topics', indexName: 'tcp_category_fk')->cascadeOnDelete();
            $table->foreignId('taxonomy_mock_id')->constrained(table: 'taxonomy_mocks', indexName: 'tcp_mock_fk')->cascadeOnDelete();
            $table->foreignId('taxonomy_mock_attempt_id')->constrained(table: 'taxonomy_mock_attempts', indexName: 'tcp_attempt_fk')->cascadeOnDelete();
            $table->string('mock_type');
            $table->decimal('weakness_score', 7, 4)->default(0);
            $table->integer('num_questions')->default(0);
            $table->integer('difficulty_easy')->default(0);
            $table->integer('difficulty_medium')->default(0);
            $table->integer('difficulty_hard')->default(0);
            $table->decimal('avg_time', 8, 2)->nullable();
            $table->integer('skip_count')->default(0);
            $table->integer('indecision_count')->default(0);
            $table->integer('fast_wrong_count')->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'taxonomy_category_topic_id'], 'tcp_user_category_idx');
            $table->index(['taxonomy_mock_attempt_id'], 'tcp_attempt_idx');
        });

        Schema::create('taxonomy_user_category_global_weaknesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained(table: 'users', indexName: 'tucgw_user_fk')->cascadeOnDelete();
            $table->foreignId('taxonomy_category_topic_id')->constrained(table: 'taxonomy_category_topics', indexName: 'tucgw_category_fk')->cascadeOnDelete();
            $table->decimal('global_weakness', 7, 4)->default(0);
            $table->decimal('normalized_weakness', 7, 4)->default(0);
            $table->decimal('evidence', 7, 4)->default(0);
            $table->decimal('recency', 7, 4)->default(0);
            $table->decimal('final_rank', 7, 4)->default(0);
            $table->integer('total_questions_seen')->default(0);
            $table->integer('observation_count')->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'taxonomy_category_topic_id'], 'tucgw_user_category_unique');
        });

        Schema::create('taxonomy_user_category_progresses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained(table: 'users', indexName: 'tucp_user_fk')->cascadeOnDelete();
            $table->foreignId('taxonomy_category_topic_id')->constrained(table: 'taxonomy_category_topics', indexName: 'tucp_category_fk')->cascadeOnDelete();
            $table->integer('mock_questions_practiced')->default(0);
            $table->integer('practice_questions_practiced')->default(0);
            $table->integer('total_questions_practiced')->default(0);
            $table->timestamp('last_practice_date')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'taxonomy_category_topic_id'], 'tucp_user_category_unique');
        });

        Schema::create('taxonomy_user_master_topic_weaknesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained(table: 'users', indexName: 'tumtw_user_fk')->cascadeOnDelete();
            $table->foreignId('taxonomy_subject_id')->constrained(table: 'taxonomy_subjects', indexName: 'tumtw_subject_fk')->cascadeOnDelete();
            $table->foreignId('taxonomy_master_topic_id')->constrained(table: 'taxonomy_master_topics', indexName: 'tumtw_master_fk')->cascadeOnDelete();
            $table->decimal('weakness_index', 7, 4)->default(0);
            $table->integer('touched_categories_count')->default(0);
            $table->integer('total_categories_count')->default(0);
            $table->decimal('coverage_ratio', 7, 4)->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'taxonomy_master_topic_id'], 'tumtw_user_master_unique');
        });

        DB::table('mock_tests')->update([
            'status' => 'draft',
            'updated_at' => now(),
        ]);

        DB::table('mock_test_questions')->delete();
        DB::table('mock_attempt_answers')->delete();
        DB::table('mock_attempts')->delete();
        DB::table('practice_session_questions')->delete();
        DB::table('practice_sessions')->delete();
        DB::table('revision_items')->delete();
        DB::table('bookmarks')->delete();
        DB::table('topic_performances')->delete();
        DB::table('user_topic_global_weaknesses')->delete();
        DB::table('readiness_snapshots')->delete();
        DB::table('recommendation_snapshots')->delete();
    }

    public function down(): void
    {
        Schema::dropIfExists('taxonomy_user_master_topic_weaknesses');
        Schema::dropIfExists('taxonomy_user_category_progresses');
        Schema::dropIfExists('taxonomy_user_category_global_weaknesses');
        Schema::dropIfExists('taxonomy_category_performances');
        Schema::dropIfExists('taxonomy_bookmarks');
        Schema::dropIfExists('taxonomy_revision_items');
        Schema::dropIfExists('taxonomy_mock_attempt_answers');
        Schema::dropIfExists('taxonomy_mock_attempts');
        Schema::dropIfExists('taxonomy_practice_session_questions');
        Schema::dropIfExists('taxonomy_practice_sessions');
    }
};
