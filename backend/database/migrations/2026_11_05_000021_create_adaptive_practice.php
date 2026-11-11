<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('practice_rule_versions',function(Blueprint $t):void {
            $t->id();$t->unsignedInteger('version')->unique();$t->string('status',20)->index();
            $t->json('rules_json');$t->char('rules_sha256',64);
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('published_at')->nullable();$t->timestamps();
        });
        Schema::create('practice_sessions',function(Blueprint $t):void {
            $t->id();$t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('exam_id')->constrained('exams')->restrictOnDelete();
            $t->foreignId('syllabus_version_id')->constrained('exam_syllabus_versions')->restrictOnDelete();
            $t->foreignId('pattern_version_id')->constrained('exam_question_pattern_versions')->restrictOnDelete();
            $t->foreignId('rule_version_id')->constrained('practice_rule_versions')->restrictOnDelete();
            $t->foreignId('weakness_run_id')->nullable()->constrained('weakness_analysis_runs')->restrictOnDelete();
            $t->char('weakness_source_sha256',64)->nullable();$t->string('mode',24);
            $t->unsignedBigInteger('subject_id')->nullable();$t->unsignedBigInteger('topic_id')->nullable();
            $t->unsignedBigInteger('concept_id')->nullable();$t->string('difficulty',12);
            $t->unsignedSmallInteger('question_count');$t->json('allocation_json');
            $t->char('paper_sha256',64);$t->string('status',18)->default('active');
            $t->timestamp('started_at');$t->timestamp('deadline_at');$t->timestamp('submitted_at')->nullable();
            $t->unsignedSmallInteger('last_position')->default(1);$t->timestamps();
            $t->index(['user_id','exam_id','status'],'idx_practice_owner');
            $t->index(['status','deadline_at'],'idx_practice_expire');
            $t->unique(['id','exam_id'],'uq_practice_session_exam');
        });
        Schema::create('practice_session_questions',function(Blueprint $t):void {
            $t->id();$t->foreignId('session_id')->constrained('practice_sessions')->restrictOnDelete();
            $t->unsignedBigInteger('exam_id');$t->foreignId('assignment_id')->constrained('question_exam_assignments')->restrictOnDelete();
            $t->foreignId('revision_id')->constrained('question_revisions')->restrictOnDelete();
            $t->unsignedBigInteger('subject_id');$t->unsignedBigInteger('concept_id');
            $t->string('difficulty',8);$t->string('bucket',24);$t->unsignedSmallInteger('position');
            $t->char('content_sha256',64);$t->longText('snapshot_json');$t->json('option_map');
            $t->timestamps();$t->foreign(['session_id','exam_id'],'fk_pq_session_exam')
                ->references(['id','exam_id'])->on('practice_sessions')->restrictOnDelete();
            $t->unique(['session_id','position']);$t->unique(['session_id','assignment_id']);
            $t->index(['exam_id','concept_id']);
        });
        Schema::create('practice_responses',function(Blueprint $t):void {
            $t->id();$t->foreignId('question_id')->unique()->constrained('practice_session_questions')->restrictOnDelete();
            $t->foreignId('session_id')->constrained('practice_sessions')->restrictOnDelete();
            $t->string('selected_label',1)->nullable();$t->string('canonical_label',1)->nullable();
            $t->string('response_state',20);$t->boolean('marked_for_review')->default(false);
            $t->unsignedInteger('revision')->default(0);$t->unsignedInteger('client_sequence')->default(0);
            $t->timestamp('visited_at')->nullable();$t->timestamps();
            $t->index(['session_id','question_id']);
        });
        Schema::create('practice_save_receipts',function(Blueprint $t):void {
            $t->id();$t->foreignId('session_id')->constrained('practice_sessions')->restrictOnDelete();
            $t->uuid('idempotency_key');$t->unsignedBigInteger('question_id');
            $t->char('payload_sha256',64);$t->json('receipt');$t->timestamp('created_at');
            $t->unique(['session_id','idempotency_key']);
        });
        Schema::create('practice_submission_receipts',function(Blueprint $t):void {
            $t->id();$t->foreignId('session_id')->unique()->constrained('practice_sessions')->restrictOnDelete();
            $t->longText('answers_json');$t->char('answers_sha256',64);
            $t->longText('result_json');$t->char('result_sha256',64);
            $t->uuid('receipt_id')->unique();$t->timestamp('created_at');
        });
        Schema::create('practice_question_exposures',function(Blueprint $t):void {
            $t->id();$t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('exam_id')->constrained('exams')->restrictOnDelete();
            $t->foreignId('session_id')->constrained('practice_sessions')->restrictOnDelete();
            $t->foreignId('question_id')->constrained('practice_session_questions')->restrictOnDelete();
            $t->char('content_sha256',64);$t->timestamp('created_at');
            $t->unique('question_id');$t->index(['user_id','exam_id','content_sha256'],'idx_practice_repeat');
        });
        Schema::create('practice_evidence_exports',function(Blueprint $t):void {
            $t->id();$t->foreignId('session_id')->unique()->constrained('practice_sessions')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('exam_id')->constrained('exams')->restrictOnDelete();
            $t->unsignedBigInteger('syllabus_version_id');$t->longText('evidence_json');
            $t->char('evidence_sha256',64);$t->timestamp('created_at');
            $t->index(['user_id','exam_id','created_at']);
        });
    }
    public function down():void {
        foreach(['practice_evidence_exports','practice_question_exposures','practice_submission_receipts',
            'practice_save_receipts','practice_responses','practice_session_questions','practice_sessions',
            'practice_rule_versions'] as $table)Schema::dropIfExists($table);
    }
};
