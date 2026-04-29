<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('taxonomy_mock_questions');
        Schema::dropIfExists('taxonomy_mocks');

        Schema::create('taxonomy_mocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taxonomy_exam_id')->constrained('taxonomy_exams')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('mock_type', 40);
            $table->unsignedInteger('total_questions');
            $table->unsignedInteger('duration_minutes');
            $table->string('order_mode', 40)->default('random');
            $table->text('comment')->nullable();
            $table->json('builder_payload');
            $table->json('summary_payload')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('taxonomy_mock_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('taxonomy_mock_id')->constrained('taxonomy_mocks')->cascadeOnDelete();
            $table->foreignId('taxonomy_question_id')->constrained('taxonomy_questions')->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->json('selection_meta')->nullable();
            $table->timestamps();

            $table->unique(['taxonomy_mock_id', 'taxonomy_question_id'], 'tmq_mock_question_unique');
            $table->unique(['taxonomy_mock_id', 'position'], 'tmq_mock_position_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('taxonomy_mock_questions');
        Schema::dropIfExists('taxonomy_mocks');
    }
};
