<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('test_results',function(Blueprint $t):void {
            $t->id();$t->foreignId('attempt_id')->unique()->constrained('test_attempts')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('exam_id')->constrained('exams')->restrictOnDelete();
            $t->foreignId('mock_test_id')->constrained('mock_tests')->restrictOnDelete();
            $t->foreignId('mock_test_version_id')->constrained('mock_test_versions')->restrictOnDelete();
            $t->unsignedBigInteger('current_revision_id')->nullable();
            $t->timestamps();
            $t->index(['user_id','exam_id','id'],'idx_result_student_exam');
            $t->index(['mock_test_version_id','id'],'idx_result_paper');
        });
        Schema::create('test_result_revisions',function(Blueprint $t):void {
            $t->id();$t->foreignId('test_result_id')->constrained('test_results')->restrictOnDelete();
            $t->unsignedSmallInteger('revision_no');
            $t->char('submission_sha256',64);$t->char('paper_sha256',64);$t->char('scoring_sha256',64);
            $t->unsignedTinyInteger('scoring_schema_version');$t->json('answer_key_overrides')->nullable();
            $t->bigInteger('total_score_milli');$t->bigInteger('maximum_score_milli');
            $t->unsignedSmallInteger('question_count');$t->unsignedSmallInteger('correct_count');
            $t->unsignedSmallInteger('wrong_count');$t->unsignedSmallInteger('explicit_skip_count');
            $t->unsignedSmallInteger('visited_blank_count');$t->unsignedSmallInteger('not_visited_count');
            $t->unsignedSmallInteger('accuracy_bps');$t->unsignedSmallInteger('attempted_count');$t->unsignedSmallInteger('marked_count');
            $t->foreignId('computed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('reason',200)->nullable();$t->timestamp('computed_at');
            $t->unique(['test_result_id','revision_no'],'uq_result_rev_no');
            $t->unique(['id','test_result_id'],'uq_result_rev_parent');
        });
        Schema::table('test_results',function(Blueprint $t):void {
            $t->foreign(['current_revision_id','id'],'fk_result_current_rev')
                ->references(['id','test_result_id'])->on('test_result_revisions')->restrictOnDelete();
        });
        Schema::create('test_result_items',function(Blueprint $t):void {
            $t->id();$t->foreignId('test_result_revision_id')->constrained('test_result_revisions')->restrictOnDelete();
            $t->unsignedSmallInteger('position');
            $t->unsignedBigInteger('exam_subject_id');$t->unsignedBigInteger('exam_micro_concept_id')->nullable();
            $t->string('effective_difficulty',12);$t->string('classification',18);
            $t->string('response_state',18);$t->char('selected_label',1)->nullable();
            $t->char('canonical_label',1)->nullable();$t->char('correct_label',1);
            $t->boolean('marked_for_review')->default(false);$t->integer('score_milli');
            $t->char('question_sha256',64);$t->unsignedInteger('active_time_seconds')->nullable();
            $t->string('time_confidence',20)->default('unavailable');
            $t->unique(['test_result_revision_id','position'],'uq_result_item_position');
            $t->index(['exam_subject_id','classification'],'idx_result_subject_class');
            $t->index(['exam_micro_concept_id','classification'],'idx_result_concept_class');
        });
        Schema::create('test_result_release_policies',function(Blueprint $t):void {
            $t->id();$t->foreignId('mock_test_version_id')->unique()->constrained('mock_test_versions')->restrictOnDelete();
            $t->timestamp('result_releases_at')->nullable();$t->timestamp('review_releases_at')->nullable();
            $t->timestamp('leaderboard_releases_at')->nullable();
            $t->boolean('leaderboard_enabled')->default(false);
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedInteger('revision')->default(1);$t->timestamps();
        });
        Schema::create('test_result_disputes',function(Blueprint $t):void {
            $t->id();$t->foreignId('attempt_id')->constrained('test_attempts')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->unsignedSmallInteger('position');$t->string('status',20)->default('open');
            $t->text('reason');$t->text('resolution')->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();$t->index(['status','created_at'],'idx_result_disputes_status');
            $t->index(['attempt_id','position'],'idx_dispute_attempt_question');
            $t->unique(['attempt_id','user_id','position'],'uq_one_dispute_per_question');
        });
        Schema::create('leaderboard_snapshots',function(Blueprint $t):void {
            $t->id();$t->foreignId('mock_test_version_id')->constrained('mock_test_versions')->restrictOnDelete();
            $t->unsignedSmallInteger('revision');$t->unsignedInteger('entry_count');
            $t->char('entries_sha256',64);$t->unsignedBigInteger('max_result_revision_id')->default(0);$t->foreignId('published_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('published_at');
            $t->unique(['mock_test_version_id','revision'],'uq_leaderboard_revision');
        });
        Schema::create('leaderboard_entries',function(Blueprint $t):void {
            $t->id();$t->foreignId('leaderboard_snapshot_id')->constrained('leaderboard_snapshots')->restrictOnDelete();
            $t->foreignId('test_result_revision_id')->constrained('test_result_revisions')->restrictOnDelete();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->unsignedInteger('rank');$t->bigInteger('score_milli');
            $t->unsignedInteger('elapsed_seconds');$t->unsignedInteger('display_order');
            $t->unsignedSmallInteger('percentile_bps')->default(0);
            $t->unique(['leaderboard_snapshot_id','user_id'],'uq_leaderboard_user');
            $t->unique(['leaderboard_snapshot_id','display_order'],'uq_leaderboard_order');
        });
        Schema::create('test_result_audit_events',function(Blueprint $t):void {
            $t->id();$t->foreignId('test_result_id')->nullable()->constrained('test_results')->restrictOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action',50);$t->json('details')->nullable();$t->timestamp('created_at');
            $t->index(['test_result_id','created_at'],'idx_result_audit');
        });
    }
    public function down():void {
        foreach(['test_result_audit_events','leaderboard_entries','leaderboard_snapshots','test_result_disputes',
            'test_result_release_policies','test_result_items'] as $name)Schema::dropIfExists($name);
        Schema::table('test_results',fn(Blueprint $t)=>$t->dropForeign('fk_result_current_rev'));
        Schema::dropIfExists('test_result_revisions');Schema::dropIfExists('test_results');
    }
};
