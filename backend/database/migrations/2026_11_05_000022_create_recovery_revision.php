<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('recovery_rule_versions',function(Blueprint $t){
            $t->id();$t->unsignedInteger('version')->unique();$t->string('status',20)->index();
            $t->json('rules_json');$t->char('rules_sha256',64);
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('published_at')->nullable();$t->timestamps();
        });
        Schema::create('student_concept_recovery_states',function(Blueprint $t){
            $t->id();$t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('exam_id')->constrained('exams')->restrictOnDelete();
            $t->foreignId('syllabus_version_id')->constrained('exam_syllabus_versions')->restrictOnDelete();
            $t->unsignedBigInteger('concept_id');
            $t->foreignId('weakness_run_id')->constrained('weakness_analysis_runs')->restrictOnDelete();
            $t->char('weakness_source_sha256',64);$t->char('evidence_lineage_sha256',64);
            $t->string('status',24)->default('ready');$t->unsignedInteger('cycle')->default(1);
            $t->timestamp('provisional_at')->nullable();$t->timestamp('verified_at')->nullable();
            $t->timestamp('last_practice_at')->nullable();$t->unsignedSmallInteger('verification_count')->default(0);
            $t->timestamps();
            $t->unique(['user_id','exam_id','syllabus_version_id','concept_id'],'uq_recovery_concept_scope');
            $t->unique(['id','exam_id'],'uq_recovery_state_exam');
            $t->index(['user_id','exam_id','status']);
        });
        Schema::create('recovery_revision_schedules',function(Blueprint $t){
            $t->id();$t->foreignId('state_id')->constrained('student_concept_recovery_states')->restrictOnDelete();
            $t->unsignedTinyInteger('day_offset');$t->unsignedInteger('cycle')->default(1);$t->timestamp('due_at');
            $t->string('status',24)->default('pending');$t->timestamp('completed_at')->nullable();
            $t->timestamps();$t->unique(['state_id','cycle','day_offset'],'uq_recovery_due_stage');
            $t->index(['status','due_at']);
        });
        Schema::create('recovery_sessions',function(Blueprint $t){
            $t->id();$t->foreignId('state_id')->constrained('student_concept_recovery_states')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('exam_id')->constrained('exams')->restrictOnDelete();
            $t->foreignId('syllabus_version_id')->constrained('exam_syllabus_versions')->restrictOnDelete();
            $t->foreignId('pattern_version_id')->constrained('exam_question_pattern_versions')->restrictOnDelete();
            $t->foreignId('rule_version_id')->constrained('recovery_rule_versions')->restrictOnDelete();
            $t->foreignId('schedule_id')->nullable()->constrained('recovery_revision_schedules')->restrictOnDelete();
            $t->unsignedBigInteger('concept_id');$t->string('mode',12);$t->string('phase',16);
            $t->string('status',20)->default('active');$t->unsignedInteger('cycle')->default(1);$t->unsignedSmallInteger('question_count');
            $t->char('paper_sha256',64);$t->timestamp('started_at');$t->timestamp('deadline_at');
            $t->timestamp('submitted_at')->nullable();$t->unsignedSmallInteger('last_position')->default(1);
            $t->timestamps();$t->foreign(['state_id','exam_id'],'fk_recovery_session_state_exam')
                ->references(['id','exam_id'])->on('student_concept_recovery_states')->restrictOnDelete();
            $t->index(['user_id','exam_id','status']);
            $t->index(['status','deadline_at']);$t->unique(['id','exam_id'],'uq_recovery_session_exam');
        });
        Schema::create('recovery_session_questions',function(Blueprint $t){
            $t->id();$t->foreignId('session_id')->constrained('recovery_sessions')->restrictOnDelete();
            $t->unsignedBigInteger('exam_id');$t->foreignId('assignment_id')->constrained('question_exam_assignments')->restrictOnDelete();
            $t->foreignId('revision_id')->constrained('question_revisions')->restrictOnDelete();
            $t->foreignId('canonical_question_id')->constrained('questions')->restrictOnDelete();
            $t->unsignedBigInteger('subject_id');$t->unsignedBigInteger('concept_id');
            $t->string('difficulty',8);$t->unsignedSmallInteger('position');
            $t->char('content_sha256',64);$t->longText('snapshot_json');$t->json('option_map');
            $t->timestamps();$t->unique(['session_id','position']);
            $t->unique(['session_id','canonical_question_id'],'uq_recovery_session_canonical_question');
            $t->foreign(['session_id','exam_id'],'fk_recovery_q_session_exam')
                ->references(['id','exam_id'])->on('recovery_sessions')->restrictOnDelete();
        });
        Schema::create('recovery_responses',function(Blueprint $t){
            $t->id();$t->foreignId('session_id')->constrained('recovery_sessions')->restrictOnDelete();
            $t->foreignId('question_id')->unique()->constrained('recovery_session_questions')->restrictOnDelete();
            $t->string('selected_label',1)->nullable();$t->string('canonical_label',1)->nullable();
            $t->string('response_state',20);$t->boolean('marked_for_review')->default(false);
            $t->unsignedInteger('revision')->default(0);$t->unsignedInteger('client_sequence')->default(0);
            $t->timestamp('visited_at')->nullable();$t->timestamps();
        });
        Schema::create('recovery_save_receipts',function(Blueprint $t){
            $t->id();$t->foreignId('session_id')->constrained('recovery_sessions')->restrictOnDelete();
            $t->foreignId('question_id')->constrained('recovery_session_questions')->restrictOnDelete();
            $t->uuid('idempotency_key');$t->char('payload_sha256',64);$t->json('receipt');
            $t->timestamp('created_at');$t->unique(['session_id','idempotency_key']);
        });
        Schema::create('recovery_submission_receipts',function(Blueprint $t){
            $t->id();$t->foreignId('session_id')->unique()->constrained('recovery_sessions')->restrictOnDelete();
            $t->uuid('receipt_id')->unique();$t->longText('answers_json');$t->char('answers_sha256',64);
            $t->longText('result_json');$t->char('result_sha256',64);
            $t->char('paper_sha256',64);$t->timestamp('created_at');
        });
        Schema::create('recovery_state_events',function(Blueprint $t){
            $t->id();$t->foreignId('state_id')->constrained('student_concept_recovery_states')->restrictOnDelete();
            $t->foreignId('session_id')->nullable()->constrained('recovery_sessions')->restrictOnDelete();
            $t->string('previous_status',24);$t->string('next_status',24);
            $t->string('reason',32);$t->char('evidence_sha256',64);$t->timestamp('created_at');
            $t->index(['state_id','created_at']);
        });
    }
    public function down():void {
        foreach(['recovery_state_events','recovery_submission_receipts','recovery_save_receipts',
            'recovery_responses','recovery_session_questions','recovery_sessions',
            'recovery_revision_schedules','student_concept_recovery_states','recovery_rule_versions'] as $table)
            Schema::dropIfExists($table);
    }
};
