<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('student_question_bookmarks',function(Blueprint $t):void {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('question_id')->constrained('questions')->restrictOnDelete();
            $t->foreignId('revision_id')->constrained('question_revisions')->restrictOnDelete();
            $t->string('source_kind',16);
            $t->unsignedBigInteger('source_session_id');
            $t->unsignedInteger('source_position');
            $t->timestamps();
            $t->unique(['user_id','revision_id'],'uq_student_bookmark_revision');
            $t->index(['user_id','created_at']);
        });
    }
    public function down():void {Schema::dropIfExists('student_question_bookmarks');}
};
