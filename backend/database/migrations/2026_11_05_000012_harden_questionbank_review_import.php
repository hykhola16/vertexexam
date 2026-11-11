<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('question_revisions',function(Blueprint $t):void {
            $t->char('identity_sha256',64)->nullable()->index('idx_question_identity');
        });
        Schema::table('question_exam_assignments',function(Blueprint $t):void {
            $t->unsignedBigInteger('draft_syllabus_version_id')->nullable();
            $t->unsignedBigInteger('draft_pattern_version_id')->nullable();
            $t->foreign('draft_syllabus_version_id','fk_q_draft_syllabus')->references('id')->on('exam_syllabus_versions')->restrictOnDelete();
            $t->foreign('draft_pattern_version_id','fk_q_draft_pattern')->references('id')->on('exam_question_pattern_versions')->restrictOnDelete();
        });
        Schema::table('question_import_batches',function(Blueprint $t):void {
            $t->unsignedBigInteger('staged_syllabus_version_id')->nullable();
            $t->unsignedBigInteger('staged_pattern_version_id')->nullable();
            $t->foreign('staged_syllabus_version_id','fk_q_import_syllabus')->references('id')->on('exam_syllabus_versions')->restrictOnDelete();
            $t->foreign('staged_pattern_version_id','fk_q_import_pattern')->references('id')->on('exam_question_pattern_versions')->restrictOnDelete();
        });
    }
    public function down():void {
        Schema::table('question_import_batches',function(Blueprint $t):void {
            $t->dropForeign('fk_q_import_pattern');$t->dropForeign('fk_q_import_syllabus');
            $t->dropColumn(['staged_pattern_version_id','staged_syllabus_version_id']);
        });
        Schema::table('question_exam_assignments',function(Blueprint $t):void {
            $t->dropForeign('fk_q_draft_pattern');$t->dropForeign('fk_q_draft_syllabus');
            $t->dropColumn(['draft_pattern_version_id','draft_syllabus_version_id']);
        });
        Schema::table('question_revisions',function(Blueprint $t):void {
            $t->dropIndex('idx_question_identity');$t->dropColumn('identity_sha256');
        });
    }
};
