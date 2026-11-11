<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        // Globally serializes simultaneous uploads of identical content, even across different exams.
        Schema::create('central_question_identities',function(Blueprint $t):void {
            $t->char('identity_sha256',64)->primary();
            $t->foreignId('question_id')->nullable()->constrained('questions')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('central_question_import_batches',function(Blueprint $t):void {
            $t->id();$t->foreignId('source_exam_id')->constrained('exams')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->string('filename',200);$t->char('sha256',64);
            $t->json('target_exam_ids');$t->json('settings');$t->string('status',24)->default('staged');
            $t->unsignedInteger('total_rows')->default(0);$t->unsignedInteger('ready_rows')->default(0);
            $t->unsignedInteger('error_rows')->default(0);$t->unsignedInteger('processed_rows')->default(0);
            $t->unsignedInteger('new_questions')->default(0);$t->unsignedInteger('shared_assignments')->default(0);
            $t->unsignedInteger('skipped_assignments')->default(0);$t->string('last_error',255)->nullable();$t->timestamps();
            $t->index(['source_exam_id','status']);
        });
        Schema::create('central_question_import_rows',function(Blueprint $t):void {
            $t->id();$t->foreignId('batch_id')->constrained('central_question_import_batches')->cascadeOnDelete();
            $t->unsignedInteger('row_no');$t->string('status',26)->default('ready');
            $t->json('source');$t->json('resolved')->nullable();$t->json('errors')->nullable();$t->json('outcome')->nullable();
            $t->timestamps();$t->unique(['batch_id','row_no']);
        });
    }
    public function down():void {Schema::dropIfExists('central_question_import_rows');Schema::dropIfExists('central_question_import_batches');Schema::dropIfExists('central_question_identities');}
};
