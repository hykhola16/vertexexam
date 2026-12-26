<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void {
        Schema::create('test_question_time_segments',function(Blueprint $t):void {
            $t->id();
            $t->foreignId('attempt_id')->constrained('test_attempts')->restrictOnDelete();
            $t->unsignedSmallInteger('position');
            $t->uuid('segment_id');
            $t->unsignedTinyInteger('duration_seconds');
            $t->timestamp('created_at');
            $t->unique(['attempt_id','segment_id'],'uq_question_time_segment');
            $t->index(['attempt_id','position'],'idx_question_time_position');
        });
    }
    public function down():void { Schema::dropIfExists('test_question_time_segments'); }
};
