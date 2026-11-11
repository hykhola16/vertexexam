<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        // Questions have one owner exam. Cross-exam use is never implicit.
        Schema::create('questions',function(Blueprint $t):void {
            $t->id();$t->foreignId('owner_exam_id')->constrained('exams')->restrictOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedBigInteger('latest_revision_id')->nullable();
            $t->string('status',18)->default('draft')->index();$t->timestamps();
        });
        Schema::create('question_revisions',function(Blueprint $t):void {
            $t->id();$t->foreignId('question_id')->constrained('questions')->restrictOnDelete();
            $t->unsignedInteger('revision_no');
            $t->longText('stem_en')->nullable();$t->longText('stem_hi')->nullable();
            $t->longText('explanation_en')->nullable();$t->longText('explanation_hi')->nullable();
            $t->char('correct_label',1);$t->unsignedTinyInteger('choice_count');
            $t->json('metadata')->nullable();$t->char('content_sha256',64);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();$t->unique(['question_id','revision_no']);
            $t->unique(['question_id','id'],'question_revision_owned_unique');
        });
        Schema::table('questions',function(Blueprint $t):void {
            $t->foreign(['id','latest_revision_id'],'fk_question_current_revision')
                ->references(['question_id','id'])->on('question_revisions')->restrictOnDelete();
        });
        Schema::create('question_revision_options',function(Blueprint $t):void {
            $t->id();$t->foreignId('revision_id')->constrained('question_revisions')->restrictOnDelete();
            $t->char('label',1);$t->text('text_en')->nullable();$t->text('text_hi')->nullable();
            $t->unsignedBigInteger('media_asset_id')->nullable();$t->timestamps();
            $t->foreign('media_asset_id')->references('id')->on('media_assets')->nullOnDelete();
            $t->unique(['revision_id','label']);
        });
        // DB composite FKs guarantee selected topic/subject belong to selected exam.
        Schema::table('exam_micro_concepts',function(Blueprint $t):void {
            $t->unique(['id','exam_id','exam_subject_id'],'uq_micro_exam_subject');
        });
        Schema::create('exam_question_pattern_versions',function(Blueprint $t):void {
            $t->id();$t->foreignId('exam_id')->constrained('exams')->restrictOnDelete();
            $t->unsignedSmallInteger('version');$t->string('state',16)->default('draft');
            // none = 4 answers, decline = 4 answers + E is explicit skip,
            // answer = 5 real answer choices (E can be correct).
            $t->string('fifth_option_mode',16);$t->unsignedTinyInteger('answer_choice_count');
            $t->decimal('correct_marks',9,3);$t->decimal('wrong_marks',9,3);
            $t->decimal('explicit_skip_marks',9,3);$t->decimal('blank_marks',9,3);
            $t->string('source_reference',255)->nullable();$t->text('source_note')->nullable();
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('published_at')->nullable();$t->timestamps();
            $t->unique(['exam_id','version']);$t->unique(['id','exam_id']);
            $t->index(['exam_id','state']);
        });
        Schema::create('question_exam_assignments',function(Blueprint $t):void {
            $t->id();$t->foreignId('question_id')->constrained('questions')->restrictOnDelete();
            $t->unsignedBigInteger('exam_id');$t->unsignedBigInteger('exam_subject_id');
            $t->unsignedBigInteger('exam_micro_concept_id')->nullable();
            $t->unsignedBigInteger('revision_id');
            $t->unsignedBigInteger('approved_syllabus_version_id')->nullable();
            $t->unsignedBigInteger('pattern_version_id')->nullable();
            $t->string('effective_difficulty',8);$t->unsignedSmallInteger('expected_seconds')->nullable();
            $t->string('status',20)->default('draft');
            $t->json('source_metadata')->nullable();$t->json('misconception_tags')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();$t->timestamps();
            $t->foreign('exam_id')->references('id')->on('exams')->restrictOnDelete();
            $t->foreign(['exam_subject_id','exam_id'],'fk_q_assign_subject')->references(['id','exam_id'])->on('exam_subjects')->restrictOnDelete();
            $t->foreign(['exam_micro_concept_id','exam_id','exam_subject_id'],'fk_q_assign_concept')
                ->references(['id','exam_id','exam_subject_id'])->on('exam_micro_concepts')->restrictOnDelete();
            $t->foreign(['question_id','revision_id'],'fk_q_assign_revision')
                ->references(['question_id','id'])->on('question_revisions')->restrictOnDelete();
            $t->foreign('approved_syllabus_version_id','fk_q_assign_syllabus')->references('id')->on('exam_syllabus_versions')->restrictOnDelete();
            $t->foreign(['pattern_version_id','exam_id'],'fk_q_assign_pattern')->references(['id','exam_id'])->on('exam_question_pattern_versions')->restrictOnDelete();
            $t->unique(['question_id','exam_id'],'uq_question_exam');
            $t->index(['exam_id','status','effective_difficulty'],'idx_q_exam_status_level');
            $t->index(['exam_subject_id','exam_micro_concept_id'],'idx_q_topic');
        });
        Schema::create('question_review_events',function(Blueprint $t):void {
            $t->id();$t->foreignId('assignment_id')->constrained('question_exam_assignments')->restrictOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action',24);$t->text('reason')->nullable();$t->json('details')->nullable();$t->timestamps();
        });
        Schema::create('question_revision_media',function(Blueprint $t):void {
            $t->id();$t->foreignId('revision_id')->constrained('question_revisions')->restrictOnDelete();
            $t->foreignId('media_asset_id')->constrained('media_assets')->restrictOnDelete();
            $t->string('context',30);$t->string('alt_en',255)->nullable();$t->string('alt_hi',255)->nullable();
            $t->unique(['revision_id','media_asset_id','context'],'uq_q_revision_media');
        });
    }
    public function down():void {
        foreach(['question_revision_media','question_review_events','question_exam_assignments',
            'exam_question_pattern_versions','question_revision_options'] as $table)Schema::dropIfExists($table);
        Schema::table('questions',fn(Blueprint $t)=>$t->dropForeign('fk_question_current_revision'));
        Schema::dropIfExists('question_revisions');Schema::dropIfExists('questions');
        Schema::table('exam_micro_concepts',fn(Blueprint $t)=>$t->dropUnique('uq_micro_exam_subject'));
    }
};
