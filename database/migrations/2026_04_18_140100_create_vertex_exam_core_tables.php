<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('exams', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('code')->nullable()->unique();
            $table->string('status')->default('active');
            $table->string('theme_color')->default('#f97316');
            $table->string('accent_color')->default('#22c55e');
            $table->text('description')->nullable();
            $table->json('highlights')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('selected_exam_id')->references('id')->on('exams')->nullOnDelete();
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->string('icon')->default('BookOpen');
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['exam_id', 'slug']);
        });

        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('topics')->nullOnDelete();
            $table->string('name');
            $table->string('slug');
            $table->unsignedTinyInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['subject_id', 'slug']);
        });

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->string('question_type')->default('mcq');
            $table->string('difficulty')->default('medium');
            $table->string('language')->default('english');
            $table->boolean('is_pyq')->default(false);
            $table->year('pyq_year')->nullable();
            $table->string('source_name')->nullable();
            $table->text('question_text');
            $table->text('explanation')->nullable();
            $table->json('ai_explanation_cache')->nullable();
            $table->json('metadata')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('question_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('option_key', 2);
            $table->text('option_text');
            $table->boolean('is_correct')->default(false);
            $table->timestamps();
            $table->unique(['question_id', 'option_key']);
        });

        Schema::create('pricing_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('plan_type')->default('premium');
            $table->integer('price')->default(0);
            $table->integer('discount_price')->nullable();
            $table->integer('duration_days')->default(30);
            $table->boolean('is_combo')->default(false);
            $table->json('covered_exam_ids')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('plan_access_rules', function (Blueprint $table) {
            $table->id();
            $table->string('plan_type')->unique();
            $table->integer('daily_mock_limit')->default(0);
            $table->integer('weekly_mock_limit')->default(0);
            $table->integer('daily_random_practice_limit')->default(0);
            $table->integer('daily_subject_practice_limit')->default(0);
            $table->boolean('hard_only')->default(false);
            $table->boolean('ai_enabled')->default(false);
            $table->json('allowed_modes')->nullable();
            $table->json('ui_copy')->nullable();
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('pricing_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('active');
            $table->string('plan_type')->default('trial');
            $table->json('exam_ids')->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->integer('amount_paid')->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('practice_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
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

        Schema::create('practice_session_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('practice_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('selected_option_id')->nullable()->constrained('question_options')->nullOnDelete();
            $table->boolean('is_correct')->nullable();
            $table->boolean('is_bookmarked')->default(false);
            $table->boolean('is_skipped')->default(false);
            $table->integer('time_spent_seconds')->default(0);
            $table->unsignedTinyInteger('position')->default(1);
            $table->timestamps();
            $table->unique(['practice_session_id', 'question_id'], 'psq_session_question_unique');
        });

        Schema::create('mock_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('category')->default('full');
            $table->string('difficulty')->default('medium');
            $table->integer('duration_minutes')->default(30);
            $table->integer('question_count')->default(30);
            $table->string('visibility_plan')->default('all');
            $table->string('status')->default('published');
            $table->json('labels')->nullable();
            $table->json('instructions')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('mock_test_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mock_test_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position')->default(1);
            $table->timestamps();
            $table->unique(['mock_test_id', 'question_id']);
        });

        Schema::create('mock_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mock_test_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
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
            $table->timestamp('submitted_at')->nullable();
            $table->json('analysis')->nullable();
            $table->timestamps();
        });

        Schema::create('mock_attempt_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mock_attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->foreignId('selected_option_id')->nullable()->constrained('question_options')->nullOnDelete();
            $table->boolean('is_correct')->nullable();
            $table->boolean('is_marked_for_review')->default(false);
            $table->boolean('is_bookmarked')->default(false);
            $table->integer('time_spent_seconds')->default(0);
            $table->unsignedTinyInteger('position')->default(1);
            $table->timestamps();
            $table->unique(['mock_attempt_id', 'question_id'], 'mock_attempt_question_unique');
        });

        Schema::create('revision_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('source')->default('wrong_question');
            $table->string('status')->default('due');
            $table->integer('strength_score')->default(0);
            $table->timestamp('due_at')->nullable();
            $table->timestamp('last_reviewed_at')->nullable();
            $table->integer('next_interval_days')->default(1);
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'question_id', 'source']);
        });

        Schema::create('bookmarks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'question_id']);
        });

        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('referred_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('referral_code');
            $table->string('status')->default('invited');
            $table->timestamp('signed_up_at')->nullable();
            $table->timestamp('premium_converted_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('referral_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referral_id')->constrained()->cascadeOnDelete();
            $table->string('reward_type');
            $table->integer('value');
            $table->timestamp('granted_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->integer('coins')->default(0);
            $table->string('direction')->default('credit');
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('exam_id')->nullable()->constrained()->nullOnDelete();
            $table->string('segment')->default('all');
            $table->string('title');
            $table->text('body');
            $table->string('type')->default('info');
            $table->string('action_url')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('marketing_assets', function (Blueprint $table) {
            $table->id();
            $table->string('asset_type')->default('banner');
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('subtitle')->nullable();
            $table->json('payload')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('group');
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('readiness_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('readiness_score', 5, 2)->default(0);
            $table->json('breakdown')->nullable();
            $table->timestamps();
        });

        Schema::create('recommendation_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->text('reason');
            $table->string('action_type');
            $table->json('payload')->nullable();
            $table->timestamps();
        });

        Schema::create('question_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->text('message');
            $table->string('status')->default('open');
            $table->timestamps();
        });

        Schema::create('user_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('action');
            $table->json('payload')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_activity_logs');
        Schema::dropIfExists('question_reports');
        Schema::dropIfExists('recommendation_snapshots');
        Schema::dropIfExists('readiness_snapshots');
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('marketing_assets');
        Schema::dropIfExists('app_notifications');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('referral_rewards');
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('bookmarks');
        Schema::dropIfExists('revision_items');
        Schema::dropIfExists('mock_attempt_answers');
        Schema::dropIfExists('mock_attempts');
        Schema::dropIfExists('mock_test_questions');
        Schema::dropIfExists('mock_tests');
        Schema::dropIfExists('practice_session_questions');
        Schema::dropIfExists('practice_sessions');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plan_access_rules');
        Schema::dropIfExists('pricing_plans');
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('topics');
        Schema::dropIfExists('subjects');
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['selected_exam_id']);
        });
        Schema::dropIfExists('exams');
        Schema::dropIfExists('personal_access_tokens');
    }
};
