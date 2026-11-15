<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::table('exam_syllabus_versions',function(Blueprint $t):void {
            $t->unique(['id','exam_id'],'uq_syllabus_id_exam');
        });
        // These named composite foreign-key replacements are a production MySQL
        // hardening layer. SQLite cannot drop named foreign keys during ALTER TABLE;
        // the composite unique key above still makes pre-existing scoped references valid.
        if(DB::getDriverName()!=='mysql')return;
        Schema::table('question_exam_assignments',function(Blueprint $t):void {
            $t->dropForeign('fk_q_assign_syllabus');
            $t->foreign(['approved_syllabus_version_id','exam_id'],'fk_q_approved_syllabus_exam')
                ->references(['id','exam_id'])->on('exam_syllabus_versions')->restrictOnDelete();
            $t->foreign(['draft_syllabus_version_id','exam_id'],'fk_q_draft_syllabus_exam')
                ->references(['id','exam_id'])->on('exam_syllabus_versions')->restrictOnDelete();
            $t->dropForeign('fk_q_draft_syllabus');
            $t->foreign(['draft_pattern_version_id','exam_id'],'fk_q_draft_pattern_exam')
                ->references(['id','exam_id'])->on('exam_question_pattern_versions')->restrictOnDelete();
            $t->dropForeign('fk_q_draft_pattern');
        });
        Schema::table('question_import_batches',function(Blueprint $t):void {
            $t->dropForeign('fk_q_import_syllabus');
            $t->foreign(['staged_syllabus_version_id','exam_id'],'fk_q_import_syllabus_exam')
                ->references(['id','exam_id'])->on('exam_syllabus_versions')->restrictOnDelete();
            $t->dropForeign('fk_q_import_pattern');
            $t->foreign(['staged_pattern_version_id','exam_id'],'fk_q_import_pattern_exam')
                ->references(['id','exam_id'])->on('exam_question_pattern_versions')->restrictOnDelete();
        });
    }
    public function down():void {
        if(DB::getDriverName()!=='mysql'){
            Schema::table('exam_syllabus_versions',fn(Blueprint $t)=>$t->dropUnique('uq_syllabus_id_exam'));
            return;
        }
        Schema::table('question_import_batches',function(Blueprint $t):void {
            $t->dropForeign('fk_q_import_pattern_exam');$t->dropForeign('fk_q_import_syllabus_exam');
            $t->foreign('staged_pattern_version_id','fk_q_import_pattern')->references('id')->on('exam_question_pattern_versions')->restrictOnDelete();
            $t->foreign('staged_syllabus_version_id','fk_q_import_syllabus')->references('id')->on('exam_syllabus_versions')->restrictOnDelete();
        });
        Schema::table('question_exam_assignments',function(Blueprint $t):void {
            $t->dropForeign('fk_q_draft_pattern_exam');$t->dropForeign('fk_q_draft_syllabus_exam');
            $t->dropForeign('fk_q_approved_syllabus_exam');
            $t->foreign('draft_pattern_version_id','fk_q_draft_pattern')->references('id')->on('exam_question_pattern_versions')->restrictOnDelete();
            $t->foreign('draft_syllabus_version_id','fk_q_draft_syllabus')->references('id')->on('exam_syllabus_versions')->restrictOnDelete();
            $t->foreign('approved_syllabus_version_id','fk_q_assign_syllabus')->references('id')->on('exam_syllabus_versions')->restrictOnDelete();
        });
        Schema::table('exam_syllabus_versions',fn(Blueprint $t)=>$t->dropUnique('uq_syllabus_id_exam'));
    }
};
