<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        // Enables a database FK that rejects cross-exam mock-to-question assignments.
        Schema::table('question_exam_assignments',function(Blueprint $t):void {
            $t->unique(['id','exam_id'],'uq_assignment_exam_mock');
        });
        Schema::create('mock_tests',function(Blueprint $t):void {
            $t->id();$t->foreignId('exam_id')->constrained('exams')->restrictOnDelete();
            $t->string('slug',120);$t->string('name_en',200);$t->string('name_hi',200)->nullable();
            $t->string('test_type',16);$t->string('status',20)->default('draft')->index();
            $t->unsignedInteger('revision')->default(1);$t->unsignedBigInteger('active_version_id')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();$t->unique(['exam_id','slug'],'uq_mock_exam_slug');$t->unique(['id','exam_id'],'uq_mock_exam');
        });
        Schema::create('mock_blueprints',function(Blueprint $t):void {
            $t->id();$t->foreignId('mock_test_id')->unique()->constrained('mock_tests')->cascadeOnDelete();
            $t->unsignedSmallInteger('question_count');$t->unsignedInteger('duration_seconds');
            $t->string('selection_mode',12);$t->string('question_order_mode',12)->default('fixed');
            $t->boolean('option_shuffle')->default(false);$t->unsignedSmallInteger('max_attempts')->default(1);
            $t->boolean('is_free')->default(false);$t->boolean('show_result_immediately')->default(true);
            $t->text('instructions_en')->nullable();$t->text('instructions_hi')->nullable();
            $t->json('access_rules')->nullable();$t->timestamps();
        });
        Schema::create('mock_blueprint_allocations',function(Blueprint $t):void {
            $t->id();$t->foreignId('mock_test_id')->constrained('mock_tests')->cascadeOnDelete();
            $t->unsignedBigInteger('exam_id');$t->unsignedBigInteger('exam_subject_id');
            $t->unsignedBigInteger('exam_micro_concept_id')->nullable();
            $t->string('difficulty',8);$t->unsignedSmallInteger('question_count');
            $t->foreign(['mock_test_id','exam_id'],'fk_alloc_mock_exam')->references(['id','exam_id'])->on('mock_tests')->cascadeOnDelete();
            $t->foreign(['exam_subject_id','exam_id'],'fk_alloc_exam_subject')->references(['id','exam_id'])->on('exam_subjects')->restrictOnDelete();
            $t->foreign(['exam_micro_concept_id','exam_id','exam_subject_id'],'fk_alloc_exam_concept')->references(['id','exam_id','exam_subject_id'])->on('exam_micro_concepts')->restrictOnDelete();
            $t->index(['mock_test_id','difficulty'],'idx_mock_alloc_diff');
        });
        Schema::create('mock_manual_questions',function(Blueprint $t):void {
            $t->id();$t->foreignId('mock_test_id')->constrained('mock_tests')->cascadeOnDelete();
            $t->unsignedBigInteger('exam_id');$t->unsignedBigInteger('assignment_id');
            $t->unsignedSmallInteger('position');
            $t->foreign(['mock_test_id','exam_id'],'fk_manual_mock_exam')->references(['id','exam_id'])->on('mock_tests')->cascadeOnDelete();
            $t->foreign(['assignment_id','exam_id'],'fk_manual_assign_exam')->references(['id','exam_id'])->on('question_exam_assignments')->restrictOnDelete();
            $t->unique(['mock_test_id','assignment_id'],'uq_manual_question');
            $t->unique(['mock_test_id','position'],'uq_manual_position');
        });
        Schema::create('mock_test_versions',function(Blueprint $t):void {
            $t->id();$t->unsignedBigInteger('mock_test_id');$t->unsignedBigInteger('exam_id');
            $t->unsignedSmallInteger('version');$t->string('state',16)->default('published');
            $t->unsignedBigInteger('syllabus_version_id');$t->unsignedBigInteger('pattern_version_id');
            $t->unsignedSmallInteger('question_count');$t->unsignedInteger('duration_seconds');
            $t->string('test_type',16);$t->string('name_en',200);$t->string('name_hi',200)->nullable();
            $t->json('blueprint_snapshot');$t->json('pattern_snapshot');$t->char('paper_sha256',64);
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('published_at');$t->timestamps();
            $t->foreign(['mock_test_id','exam_id'],'fk_version_mock_exam')->references(['id','exam_id'])->on('mock_tests')->restrictOnDelete();
            $t->foreign(['syllabus_version_id','exam_id'],'fk_version_syllabus_exam')->references(['id','exam_id'])->on('exam_syllabus_versions')->restrictOnDelete();
            $t->foreign(['pattern_version_id','exam_id'],'fk_version_pattern_exam')->references(['id','exam_id'])->on('exam_question_pattern_versions')->restrictOnDelete();
            $t->unique(['mock_test_id','version'],'uq_mock_version');$t->unique(['id','exam_id'],'uq_mock_version_exam');
            $t->unique(['id','mock_test_id','exam_id'],'uq_mock_version_test_exam');
        });
        Schema::create('mock_test_questions',function(Blueprint $t):void {
            $t->id();$t->unsignedBigInteger('mock_test_version_id');$t->unsignedBigInteger('exam_id');
            $t->unsignedBigInteger('assignment_id');$t->foreignId('revision_id')->constrained('question_revisions')->restrictOnDelete();
            $t->unsignedBigInteger('exam_subject_id');$t->unsignedBigInteger('exam_micro_concept_id')->nullable();
            $t->string('effective_difficulty',8);$t->unsignedSmallInteger('position');
            $t->char('content_sha256',64);$t->json('question_snapshot');$t->timestamps();
            $t->foreign(['mock_test_version_id','exam_id'],'fk_paper_version_exam')->references(['id','exam_id'])->on('mock_test_versions')->restrictOnDelete();
            $t->foreign(['assignment_id','exam_id'],'fk_paper_assign_exam')->references(['id','exam_id'])->on('question_exam_assignments')->restrictOnDelete();
            $t->unique(['mock_test_version_id','position'],'uq_paper_position');
            $t->unique(['mock_test_version_id','assignment_id'],'uq_paper_assignment');
        });
        // Scheduling can change only before live start. Every change is audited in append-only event rows.
        Schema::create('mock_test_schedules',function(Blueprint $t):void {
            $t->id();$t->unsignedBigInteger('mock_test_id');$t->unsignedBigInteger('exam_id');
            $t->unsignedBigInteger('mock_test_version_id');
            $t->timestamp('starts_at');$t->timestamp('join_closes_at');$t->timestamp('ends_at');
            $t->timestamp('result_releases_at')->nullable();$t->string('status',18)->default('scheduled');
            $t->boolean('allow_late_join')->default(true);$t->unsignedInteger('revision')->default(1);
            $t->foreign(['mock_test_id','exam_id'],'fk_schedule_mock_exam')->references(['id','exam_id'])->on('mock_tests')->restrictOnDelete();
            $t->foreign(['mock_test_version_id','mock_test_id','exam_id'],'fk_schedule_version_test_exam')
                ->references(['id','mock_test_id','exam_id'])->on('mock_test_versions')->restrictOnDelete();
            $t->unique('mock_test_id','uq_mock_live_schedule');
        });
        Schema::create('mock_test_events',function(Blueprint $t):void {
            $t->id();$t->foreignId('mock_test_id')->constrained('mock_tests')->restrictOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('event',40);$t->json('details')->nullable();$t->timestamp('created_at');
            $t->index(['mock_test_id','created_at']);
        });
    }
    public function down():void {
        foreach(['mock_test_events','mock_test_schedules','mock_test_questions','mock_test_versions','mock_manual_questions','mock_blueprint_allocations','mock_blueprints','mock_tests'] as $table)Schema::dropIfExists($table);
        Schema::table('question_exam_assignments',fn(Blueprint $t)=>$t->dropUnique('uq_assignment_exam_mock'));
    }
};
