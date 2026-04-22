<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('topic_performances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mock_test_id')->constrained('mock_tests')->cascadeOnDelete();
            $table->foreignId('mock_attempt_id')->constrained('mock_attempts')->cascadeOnDelete();
            $table->string('mock_type');
            $table->decimal('weakness_score', 8, 2)->default(0);
            $table->unsignedInteger('num_questions')->default(0);
            $table->unsignedInteger('difficulty_easy')->default(0);
            $table->unsignedInteger('difficulty_medium')->default(0);
            $table->unsignedInteger('difficulty_hard')->default(0);
            $table->decimal('avg_time', 8, 2)->nullable();
            $table->unsignedInteger('skip_count')->default(0);
            $table->unsignedInteger('indecision_count')->default(0);
            $table->unsignedInteger('fast_wrong_count')->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['mock_attempt_id', 'topic_id'], 'topic_performance_attempt_topic_unique');
            $table->index(['user_id', 'topic_id']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('topic_performances');
    }
};
