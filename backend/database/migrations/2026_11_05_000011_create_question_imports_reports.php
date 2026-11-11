<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('question_import_batches',function(Blueprint $t):void {
            $t->id();$t->foreignId('exam_id')->constrained('exams')->restrictOnDelete();
            $t->unsignedBigInteger('exam_subject_id');
            $t->foreign(['exam_subject_id','exam_id'],'fk_import_exam_subject')->references(['id','exam_id'])->on('exam_subjects')->restrictOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('source_filename',200);$t->char('upload_sha256',64);
            $t->string('status',18)->default('staged');$t->unsignedInteger('total_rows')->default(0);
            $t->unsignedInteger('valid_rows')->default(0);$t->unsignedInteger('invalid_rows')->default(0);
            $t->unsignedInteger('imported_rows')->default(0);$t->timestamps();
            $t->index(['exam_id','status']);
        });
        Schema::create('question_import_rows',function(Blueprint $t):void {
            $t->id();$t->foreignId('batch_id')->constrained('question_import_batches')->cascadeOnDelete();
            $t->unsignedInteger('row_no');$t->string('status',16);
            $t->json('payload');$t->json('errors')->nullable();
            $t->foreignId('created_question_id')->nullable()->constrained('questions')->nullOnDelete();
            $t->timestamps();$t->unique(['batch_id','row_no']);
        });
        Schema::create('question_reports',function(Blueprint $t):void {
            $t->id();$t->foreignId('assignment_id')->constrained('question_exam_assignments')->restrictOnDelete();
            $t->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('reason',40);$t->text('description')->nullable();
            $t->string('status',18)->default('open');$t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('resolution')->nullable();$t->timestamps();$t->index(['status','created_at']);
        });
    }
    public function down():void {
        Schema::dropIfExists('question_reports');Schema::dropIfExists('question_import_rows');Schema::dropIfExists('question_import_batches');
    }
};
