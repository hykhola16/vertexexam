<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
  public function up():void {
    Schema::create('student_admin_notes', function(Blueprint $t):void {
      $t->id();
      $t->foreignId('user_id')->constrained('users')->restrictOnDelete();
      $t->foreignId('admin_id')->constrained('users')->restrictOnDelete();
      $t->string('category',30);
      $t->text('body');
      $t->timestamps();
      $t->index(['user_id','created_at']);
    });
    Schema::create('student_deletion_reviews', function(Blueprint $t):void {
      $t->id();
      $t->foreignId('deletion_request_id')->unique()->constrained('account_deletion_requests')->restrictOnDelete();
      $t->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
      $t->string('review_status',30);
      $t->string('reason',500);
      $t->timestamp('reviewed_at');
      $t->timestamps();
    });
  }
  public function down():void {
    Schema::dropIfExists('student_deletion_reviews');
    Schema::dropIfExists('student_admin_notes');
  }
};