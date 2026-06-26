<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_question_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('job_name');
            $table->foreignId('taxonomy_exam_id')->constrained('taxonomy_exams')->cascadeOnDelete();
            $table->string('status', 40)->default('planned')->index();
            $table->string('language_mode', 40)->default('bilingual');
            $table->string('explanation_mode', 40)->default('required');
            $table->unsignedTinyInteger('options_count')->default(4);
            $table->unsignedSmallInteger('batch_size')->default(20);
            $table->unsignedSmallInteger('cooldown_seconds')->default(30);
            $table->unsignedInteger('target_total_questions')->default(0);
            $table->unsignedInteger('generated_total_questions')->default(0);
            $table->unsignedInteger('approved_total_questions')->default(0);
            $table->unsignedInteger('flagged_total_questions')->default(0);
            $table->unsignedInteger('imported_total_questions')->default(0);
            $table->decimal('estimated_cost_usd', 10, 4)->default(0);
            $table->decimal('actual_cost_usd', 10, 4)->default(0);
            $table->foreignId('current_subject_id')->nullable()->constrained('taxonomy_subjects')->nullOnDelete();
            $table->foreignId('current_master_topic_id')->nullable()->constrained('taxonomy_master_topics')->nullOnDelete();
            $table->foreignId('current_category_topic_id')->nullable()->constrained('taxonomy_category_topics')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_question_job_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_question_job_id')->constrained('ai_question_jobs')->cascadeOnDelete();
            $table->foreignId('taxonomy_subject_id')->constrained('taxonomy_subjects')->cascadeOnDelete();
            $table->string('status', 40)->default('pending')->index();
            $table->longText('rule_text');
            $table->unsignedInteger('target_questions')->default(0);
            $table->unsignedInteger('generated_questions')->default(0);
            $table->unsignedInteger('approved_questions')->default(0);
            $table->unsignedInteger('flagged_questions')->default(0);
            $table->unsignedInteger('imported_questions')->default(0);
            $table->string('difficulty_strategy', 40)->default('equal_mix');
            $table->json('difficulty_mix')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['ai_question_job_id', 'taxonomy_subject_id'], 'ai_question_job_subject_unique');
        });

        Schema::create('ai_question_job_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_question_job_subject_id')->constrained('ai_question_job_subjects')->cascadeOnDelete();
            $table->foreignId('taxonomy_master_topic_id')->constrained('taxonomy_master_topics')->cascadeOnDelete();
            $table->foreignId('taxonomy_category_topic_id')->constrained('taxonomy_category_topics')->cascadeOnDelete();
            $table->string('status', 40)->default('pending')->index();
            $table->unsignedInteger('allocated_questions')->default(0);
            $table->unsignedInteger('generated_questions')->default(0);
            $table->unsignedInteger('approved_questions')->default(0);
            $table->unsignedInteger('flagged_questions')->default(0);
            $table->unsignedInteger('imported_questions')->default(0);
            $table->longText('category_rule_text')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['ai_question_job_subject_id', 'taxonomy_category_topic_id'], 'ai_question_job_category_unique');
        });

        Schema::create('ai_question_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_question_job_id')->constrained('ai_question_jobs')->cascadeOnDelete();
            $table->foreignId('ai_question_job_subject_id')->constrained('ai_question_job_subjects')->cascadeOnDelete();
            $table->foreignId('ai_question_job_category_id')->constrained('ai_question_job_categories')->cascadeOnDelete();
            $table->foreignId('taxonomy_subject_id')->constrained('taxonomy_subjects')->cascadeOnDelete();
            $table->foreignId('taxonomy_master_topic_id')->constrained('taxonomy_master_topics')->cascadeOnDelete();
            $table->foreignId('taxonomy_category_topic_id')->constrained('taxonomy_category_topics')->cascadeOnDelete();
            $table->unsignedInteger('batch_number')->default(1);
            $table->unsignedInteger('requested_question_count')->default(0);
            $table->unsignedInteger('generated_question_count')->default(0);
            $table->unsignedInteger('approved_question_count')->default(0);
            $table->unsignedInteger('flagged_question_count')->default(0);
            $table->string('status', 40)->default('queued')->index();
            $table->string('prompt_version', 40)->default('v1');
            $table->json('rule_snapshot')->nullable();
            $table->longText('request_prompt')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->json('validation_summary')->nullable();
            $table->string('api_provider', 40)->nullable();
            $table->string('api_model', 120)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->decimal('estimated_cost_usd', 10, 4)->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cooldown_until')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_generated_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_question_job_id')->constrained('ai_question_jobs')->cascadeOnDelete();
            $table->foreignId('ai_question_batch_id')->constrained('ai_question_batches')->cascadeOnDelete();
            $table->foreignId('ai_question_job_subject_id')->constrained('ai_question_job_subjects')->cascadeOnDelete();
            $table->foreignId('ai_question_job_category_id')->constrained('ai_question_job_categories')->cascadeOnDelete();
            $table->foreignId('taxonomy_exam_id')->constrained('taxonomy_exams')->cascadeOnDelete();
            $table->foreignId('taxonomy_subject_id')->constrained('taxonomy_subjects')->cascadeOnDelete();
            $table->foreignId('taxonomy_master_topic_id')->constrained('taxonomy_master_topics')->cascadeOnDelete();
            $table->foreignId('taxonomy_category_topic_id')->constrained('taxonomy_category_topics')->cascadeOnDelete();
            $table->string('status', 40)->default('generated')->index();
            $table->unsignedInteger('row_number')->default(1);
            $table->string('question_uid')->nullable();
            $table->longText('question_text_en')->nullable();
            $table->longText('question_text_hi')->nullable();
            $table->longText('option_a_en')->nullable();
            $table->longText('option_b_en')->nullable();
            $table->longText('option_c_en')->nullable();
            $table->longText('option_d_en')->nullable();
            $table->longText('option_a_hi')->nullable();
            $table->longText('option_b_hi')->nullable();
            $table->longText('option_c_hi')->nullable();
            $table->longText('option_d_hi')->nullable();
            $table->string('correct_option', 5)->nullable();
            $table->longText('explanation_en')->nullable();
            $table->longText('explanation_hi')->nullable();
            $table->string('difficulty', 40)->nullable();
            $table->string('source_name')->nullable();
            $table->string('tag')->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('validation_flags')->nullable();
            $table->text('review_notes')->nullable();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('imported_to_bank_at')->nullable();
            $table->foreignId('bank_question_id')->nullable()->constrained('taxonomy_questions')->nullOnDelete();
            $table->json('raw_payload')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_generated_questions');
        Schema::dropIfExists('ai_question_batches');
        Schema::dropIfExists('ai_question_job_categories');
        Schema::dropIfExists('ai_question_job_subjects');
        Schema::dropIfExists('ai_question_jobs');
    }
};
