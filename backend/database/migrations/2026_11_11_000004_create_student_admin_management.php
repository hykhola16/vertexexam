<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
  public function up():void {
    Schema::create('student_admin_notes', function(Blueprint $t):void {
      $t->id();
      $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
      $t->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
      $t->string('category',30);
      $t->text('body');
      $t->timestamps();
      $t->index(['user_id','created_at']);
    });
    Schema::create('student_directory_saved_views',function(Blueprint $t):void{
      $t->id();
      $t->foreignId('staff_id')->constrained('users')->cascadeOnDelete();
      $t->string('name',60);
      $t->json('filters_json');
      $t->timestamps();
      $t->unique(['staff_id','name']);
    });
    Schema::create('student_deletion_reviews', function(Blueprint $t):void {
      $t->id();
      $t->foreignId('deletion_request_id')->unique()->constrained('account_deletion_requests')->cascadeOnDelete();
      $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
      $t->string('review_status',30);
      $t->string('reason',500);
      $t->timestamp('reviewed_at');
      $t->timestamps();
    });
  }
  public function down():void {
    Schema::dropIfExists('student_directory_saved_views');
    Schema::dropIfExists('student_deletion_reviews');
    Schema::dropIfExists('student_admin_notes');
  }
};