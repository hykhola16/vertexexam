<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void {
        Schema::create('weakness_engine_versions',function(Blueprint $t):void {
            $t->id();$t->unsignedInteger('version')->unique();
            $t->string('status',16)->default('draft')->index();
            $t->json('rules_json');$t->char('rules_sha256',64);
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('published_at')->nullable();$t->timestamps();
        });
        Schema::create('weakness_analysis_runs',function(Blueprint $t):void {
            $t->id();$t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('exam_id')->constrained('exams')->restrictOnDelete();
            $t->foreignId('syllabus_version_id')->constrained('exam_syllabus_versions')->restrictOnDelete();
            $t->foreignId('engine_version_id')->constrained('weakness_engine_versions')->restrictOnDelete();
            $t->string('status',16)->default('processing');
            $t->char('source_sha256',64);$t->char('report_sha256',64)->nullable();$t->longText('report_json')->nullable();
            $t->unsignedInteger('result_count')->default(0);
            $t->unsignedInteger('evidence_count')->default(0);
            $t->boolean('sample_truncated')->default(false);
            $t->unsignedSmallInteger('coverage_bps')->default(0);
            $t->unsignedSmallInteger('assessed_coverage_bps')->default(0);
            $t->unsignedInteger('concept_count')->default(0);
            $t->text('last_error')->nullable();$t->timestamp('completed_at')->nullable();$t->timestamps();
            $t->unique(['user_id','exam_id','syllabus_version_id','engine_version_id','source_sha256'],'uq_weakness_idempotent_run');
            $t->unique(['id','user_id','exam_id','syllabus_version_id'],'uq_weakness_run_scope');
            $t->index(['exam_id','status','created_at'],'idx_weakness_admin_status');
        });
        Schema::create('student_exam_weakness_profiles',function(Blueprint $t):void {
            $t->id();$t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('exam_id')->constrained('exams')->restrictOnDelete();
            $t->foreignId('syllabus_version_id')->constrained('exam_syllabus_versions')->restrictOnDelete();
            $t->unsignedBigInteger('current_run_id')->nullable();$t->timestamps();
            $t->unique(['user_id','exam_id','syllabus_version_id'],'uq_weakness_profile_scope');
            $t->foreign(['current_run_id','user_id','exam_id','syllabus_version_id'],'fk_current_weakness_run')
                ->references(['id','user_id','exam_id','syllabus_version_id'])->on('weakness_analysis_runs')->restrictOnDelete();
        });
        Schema::create('weakness_concept_scores',function(Blueprint $t):void {
            $t->id();$t->foreignId('run_id')->constrained('weakness_analysis_runs')->restrictOnDelete();
            $t->unsignedBigInteger('concept_id');$t->unsignedBigInteger('exam_subject_id');
            $t->unsignedBigInteger('category_id')->nullable();
            $t->string('name_en',160);$t->string('name_hi',160);
            $t->string('severity',16);$t->string('evidence_status',16);
            $t->unsignedSmallInteger('mastery_bps');$t->unsignedSmallInteger('confidence_bps');
            $t->unsignedSmallInteger('priority_bps');
            $t->unsignedInteger('independent_questions');$t->unsignedInteger('distinct_tests');
            $t->unsignedInteger('correct_count');$t->unsignedInteger('wrong_count');
            $t->unsignedInteger('explicit_skip_count');$t->unsignedInteger('visited_blank_count');
            $t->unsignedInteger('not_visited_count');$t->unsignedInteger('repeated_question_count');
            $t->string('trend',24);$t->string('recommendation',24);
            $t->json('prerequisite_candidates')->nullable();
            $t->unique(['run_id','concept_id'],'uq_weakness_run_concept');
            $t->index(['run_id','priority_bps'],'idx_weakness_priority');
        });
        Schema::create('weakness_evidence_items',function(Blueprint $t):void {
            $t->id();$t->foreignId('run_id')->constrained('weakness_analysis_runs')->restrictOnDelete();
            $t->foreignId('result_revision_id')->constrained('test_result_revisions')->restrictOnDelete();
            $t->foreignId('result_item_id')->constrained('test_result_items')->restrictOnDelete();
            $t->unsignedBigInteger('concept_id');$t->unsignedBigInteger('exam_subject_id');
            $t->char('question_sha256',64);$t->string('classification',18);
            $t->string('difficulty',12);$t->string('time_confidence',20);
            $t->boolean('independent_answer')->default(false);
            $t->timestamp('observed_at');
            $t->unique(['run_id','result_item_id'],'uq_weakness_evidence_once');
            $t->index(['run_id','concept_id','independent_answer'],'idx_weakness_evidence_concept');
        });
    }
    public function down():void {
        foreach(['weakness_evidence_items','weakness_concept_scores','student_exam_weakness_profiles',
            'weakness_analysis_runs','weakness_engine_versions'] as $name)Schema::dropIfExists($name);
    }
};
