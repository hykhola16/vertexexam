<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_dashboard_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->nullable()->constrained('taxonomy_exams')->nullOnDelete();
            $table->json('overview')->nullable();
            $table->json('readiness')->nullable();
            $table->json('subject_performance')->nullable();
            $table->json('trends')->nullable();
            $table->json('revision_summary')->nullable();
            $table->json('coach')->nullable();
            $table->json('recommendation')->nullable();
            $table->json('today_target')->nullable();
            $table->timestamp('computed_at')->nullable();
            $table->string('calculation_status', 32)->default('pending')->index();
            $table->unsignedInteger('calculation_version')->default(1);
            $table->string('last_error_code', 64)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'exam_id'], 'student_dashboard_snapshots_user_exam_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_dashboard_snapshots');
    }
};
