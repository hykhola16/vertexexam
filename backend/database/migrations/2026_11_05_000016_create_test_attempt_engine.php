<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void {
        // Compound keys ensure an attempt, a published paper and all its questions belong to one exam.
        Schema::table('mock_test_questions',function(Blueprint $t):void {
            $t->unique(['id','mock_test_version_id','exam_id'],'uq_paperq_parent_exam');
        });
        Schema::create('test_attempts',function(Blueprint $t):void {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->unsignedBigInteger('exam_id');$t->unsignedBigInteger('mock_test_id');$t->unsignedBigInteger('mock_test_version_id');
            $t->string('status',24)->default('active');
            $t->timestamp('started_at');$t->timestamp('deadline_at');
            $t->timestamp('submitted_at')->nullable();$t->timestamp('finalized_at')->nullable();
            $t->string('final_reason',32)->nullable();
            $t->unsignedSmallInteger('last_position')->default(1);
            $t->unsignedInteger('revision')->default(1);
            $t->timestamps();
            $t->foreign(['mock_test_id','exam_id'],'fk_attempt_mock_exam')->references(['id','exam_id'])->on('mock_tests')->restrictOnDelete();
            $t->foreign(['mock_test_version_id','mock_test_id','exam_id'],'fk_attempt_ver_mock_exam')
                ->references(['id','mock_test_id','exam_id'])->on('mock_test_versions')->restrictOnDelete();
            $t->index(['user_id','mock_test_id','status'],'idx_attempt_user_mock');
            $t->index(['status','deadline_at'],'idx_attempt_expiration');
            $t->unique(['id','mock_test_version_id','exam_id'],'uq_attempt_ver_exam');
        });
        Schema::create('test_attempt_questions',function(Blueprint $t):void {
            $t->id();$t->unsignedBigInteger('attempt_id');$t->unsignedBigInteger('mock_test_version_id');
            $t->unsignedBigInteger('exam_id');$t->unsignedBigInteger('mock_test_question_id');
            $t->unsignedSmallInteger('position');$t->json('option_map');
            $t->timestamps();
            $t->foreign(['attempt_id','mock_test_version_id','exam_id'],'fk_aq_attempt_ver_exam')
                ->references(['id','mock_test_version_id','exam_id'])->on('test_attempts')->restrictOnDelete();
            $t->foreign(['mock_test_question_id','mock_test_version_id','exam_id'],'fk_aq_paper_ver_exam')
                ->references(['id','mock_test_version_id','exam_id'])->on('mock_test_questions')->restrictOnDelete();
            $t->unique(['attempt_id','position'],'uq_attempt_position');
            $t->unique(['attempt_id','mock_test_question_id'],'uq_attempt_paperq');
        });
        Schema::create('test_responses',function(Blueprint $t):void {
            $t->id();$t->unsignedBigInteger('attempt_id');$t->unsignedSmallInteger('position');
            $t->string('selected_label',1)->nullable();$t->string('canonical_label',1)->nullable();
            $t->string('response_state',24)->default('blank');
            $t->boolean('marked_for_review')->default(false);
            $t->timestamp('visited_at')->nullable();$t->timestamp('last_answered_at')->nullable();
            $t->unsignedInteger('client_sequence')->default(0);$t->unsignedInteger('revision')->default(0);
            $t->timestamps();
            $t->foreign(['attempt_id','position'],'fk_response_attempt_position')->references(['attempt_id','position'])->on('test_attempt_questions')->restrictOnDelete();
            $t->unique(['attempt_id','position'],'uq_response_attempt_position');
        });
        Schema::create('test_save_requests',function(Blueprint $t):void {
            $t->id();$t->foreignId('attempt_id')->constrained('test_attempts')->restrictOnDelete();
            $t->uuid('idempotency_key');$t->unsignedSmallInteger('position');
            $t->unsignedInteger('client_sequence');$t->char('payload_sha256',64);
            $t->json('receipt');$t->timestamp('created_at');
            $t->unique(['attempt_id','idempotency_key'],'uq_attempt_idempotency');
        });
        Schema::create('test_attempt_events',function(Blueprint $t):void {
            $t->id();$t->foreignId('attempt_id')->constrained('test_attempts')->restrictOnDelete();
            $t->string('event',40);$t->unsignedSmallInteger('position')->nullable();
            $t->json('details')->nullable();$t->timestamp('created_at');
            $t->index(['attempt_id','created_at'],'idx_attempt_event_time');
        });
        Schema::create('test_submission_receipts',function(Blueprint $t):void {
            $t->id();$t->foreignId('attempt_id')->unique()->constrained('test_attempts')->restrictOnDelete();
            $t->uuid('receipt_id')->unique();$t->string('reason',32);
            $t->unsignedSmallInteger('answered_count');$t->unsignedSmallInteger('explicit_skip_count');
            $t->unsignedSmallInteger('blank_count');$t->unsignedSmallInteger('marked_count');
            $t->char('answers_sha256',64);$t->timestamp('created_at');
        });
    }
    public function down():void {
        foreach(['test_submission_receipts','test_attempt_events','test_save_requests','test_responses','test_attempt_questions','test_attempts'] as $table)
            Schema::dropIfExists($table);
        Schema::table('mock_test_questions',fn(Blueprint $t)=>$t->dropUnique('uq_paperq_parent_exam'));
    }
};
