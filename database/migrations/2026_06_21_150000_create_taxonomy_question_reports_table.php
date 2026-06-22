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
        Schema::dropIfExists('taxonomy_question_reports');

        Schema::create('taxonomy_question_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taxonomy_question_id')
                ->constrained('taxonomy_questions', indexName: 'tqr_question_fk')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->nullable()
                ->constrained(indexName: 'tqr_user_fk')
                ->nullOnDelete();
            $table->foreignId('taxonomy_mock_attempt_id')
                ->nullable()
                ->constrained('taxonomy_mock_attempts', indexName: 'tqr_attempt_fk')
                ->nullOnDelete();
            $table->foreignId('taxonomy_mock_attempt_answer_id')
                ->nullable()
                ->constrained('taxonomy_mock_attempt_answers', indexName: 'tqr_attempt_answer_fk')
                ->nullOnDelete();
            $table->string('issue_type', 40);
            $table->text('more_info')->nullable();
            $table->string('reported_via', 20)->default('unknown');
            $table->json('question_snapshot')->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('users', indexName: 'tqr_reviewer_fk')
                ->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['taxonomy_question_id', 'user_id'], 'taxonomy_question_reports_unique_reporter');
            $table->index(['status', 'created_at'], 'taxonomy_question_reports_status_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('taxonomy_question_reports');
    }
};
