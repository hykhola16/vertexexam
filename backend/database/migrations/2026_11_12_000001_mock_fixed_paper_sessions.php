<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('mock_fixed_paper_sessions',function(Blueprint $t):void {
            $t->id();$t->foreignId('mock_test_id')->constrained('mock_tests')->restrictOnDelete();
            $t->foreignId('central_import_batch_id')->constrained('central_question_import_batches')->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status',25)->default('editing');
            $t->string('source_reference',255)->nullable();
            $t->text('verification_notes')->nullable();$t->timestamp('reviewed_at')->nullable();
            $t->timestamps();$t->index(['mock_test_id','status']);
        });
        Schema::create('mock_fixed_paper_items',function(Blueprint $t):void {
            $t->id();$t->foreignId('session_id')->constrained('mock_fixed_paper_sessions')->cascadeOnDelete();
            $t->foreignId('import_row_id')->nullable()->constrained('central_question_import_rows')->restrictOnDelete();
            $t->foreignId('assignment_id')->nullable()->constrained('question_exam_assignments')->restrictOnDelete();
            $t->unsignedSmallInteger('position');$t->timestamps();
            $t->unique(['session_id','position']);$t->unique(['session_id','import_row_id']);
            $t->unique(['session_id','assignment_id']);
        });
    }
    public function down():void {
        Schema::dropIfExists('mock_fixed_paper_items');
        Schema::dropIfExists('mock_fixed_paper_sessions');
    }
};
