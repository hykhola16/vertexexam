<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        $sqlite=Schema::getConnection()->getDriverName()==='sqlite';
        Schema::table('exam_syllabus_versions',function(Blueprint $t):void {
            $t->unique(['id','exam_id'],'uq_syllabus_id_exam');
        });
        Schema::table('question_exam_assignments',function(Blueprint $t)use($sqlite):void {
            $t->dropForeign($sqlite?['approved_syllabus_version_id']:'fk_q_assign_syllabus');
            $t->foreign(['approved_syllabus_version_id','exam_id'],'fk_q_approved_syllabus_exam')
                ->references(['id','exam_id'])->on('exam_syllabus_versions')->restrictOnDelete();
            $t->foreign(['draft_syllabus_version_id','exam_id'],'fk_q_draft_syllabus_exam')
                ->references(['id','exam_id'])->on('exam_syllabus_versions')->restrictOnDelete();
            $t->dropForeign($sqlite?['draft_syllabus_version_id']:'fk_q_draft_syllabus');
            $t->foreign(['draft_pattern_version_id','exam_id'],'fk_q_draft_pattern_exam')
                ->references(['id','exam_id'])->on('exam_question_pattern_versions')->restrictOnDelete();
            $t->dropForeign($sqlite?['draft_pattern_version_id']:'fk_q_draft_pattern');
        });
        Schema::table('question_import_batches',function(Blueprint $t)use($sqlite):void {
            $t->dropForeign($sqlite?['staged_syllabus_version_id']:'fk_q_import_syllabus');
            $t->foreign(['staged_syllabus_version_id','exam_id'],'fk_q_import_syllabus_exam')
                ->references(['id','exam_id'])->on('exam_syllabus_versions')->restrictOnDelete();
            $t->dropForeign($sqlite?['staged_pattern_version_id']:'fk_q_import_pattern');
            $t->foreign(['staged_pattern_version_id','exam_id'],'fk_q_import_pattern_exam')
                ->references(['id','exam_id'])->on('exam_question_pattern_versions')->restrictOnDelete();
        });
    }
    public function down():void {
        $sqlite=Schema::getConnection()->getDriverName()==='sqlite';
        Schema::table('question_import_batches',function(Blueprint $t)use($sqlite):void {
            $t->dropForeign($sqlite?['staged_pattern_version_id','exam_id']:'fk_q_import_pattern_exam');
            $t->dropForeign($sqlite?['staged_syllabus_version_id','exam_id']:'fk_q_import_syllabus_exam');
            $t->foreign('staged_pattern_version_id','fk_q_import_pattern')->references('id')->on('exam_question_pattern_versions')->restrictOnDelete();
            $t->foreign('staged_syllabus_version_id','fk_q_import_syllabus')->references('id')->on('exam_syllabus_versions')->restrictOnDelete();
        });
        Schema::table('question_exam_assignments',function(Blueprint $t)use($sqlite):void {
            $t->dropForeign($sqlite?['draft_pattern_version_id','exam_id']:'fk_q_draft_pattern_exam');
            $t->dropForeign($sqlite?['draft_syllabus_version_id','exam_id']:'fk_q_draft_syllabus_exam');
            $t->dropForeign($sqlite?['approved_syllabus_version_id','exam_id']:'fk_q_approved_syllabus_exam');
            $t->foreign('draft_pattern_version_id','fk_q_draft_pattern')->references('id')->on('exam_question_pattern_versions')->restrictOnDelete();
            $t->foreign('draft_syllabus_version_id','fk_q_draft_syllabus')->references('id')->on('exam_syllabus_versions')->restrictOnDelete();
            $t->foreign('approved_syllabus_version_id','fk_q_assign_syllabus')->references('id')->on('exam_syllabus_versions')->restrictOnDelete();
        });
        Schema::table('exam_syllabus_versions',fn(Blueprint $t)=>$t->dropUnique('uq_syllabus_id_exam'));
    }
};
