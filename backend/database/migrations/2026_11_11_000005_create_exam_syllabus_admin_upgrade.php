<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
  public function up():void {
    Schema::table('exams',function(Blueprint $t):void{
       $t->string('syllabus_source_url',1000)->nullable();
       $t->string('syllabus_source_reference',255)->nullable();
       $t->date('syllabus_effective_date')->nullable();
    });
    Schema::create('exam_taxonomy_import_batches',function(Blueprint $t):void {
       $t->id();
       $t->foreignId('exam_id')->constrained('exams')->restrictOnDelete();
       $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
       $t->unsignedInteger('base_revision');
       $t->string('filename',200);
       $t->char('sha256',64);
       $t->string('status',25)->default('staged');
       $t->longText('preview_json');
       $t->timestamp('expires_at');
       $t->timestamp('committed_at')->nullable();
       $t->timestamps();
       $t->index(['exam_id','created_by','status']);
    });
  }
  public function down():void{
    Schema::dropIfExists('exam_taxonomy_import_batches');
    Schema::table('exams',function(Blueprint $t):void{
      $t->dropColumn(['syllabus_source_url','syllabus_source_reference','syllabus_effective_date']);
    });
  }
};