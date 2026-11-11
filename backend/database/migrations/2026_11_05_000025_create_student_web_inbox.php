<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('student_notifications', function(Blueprint $table):void {
            $table->id();$table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('event_key',100)->nullable();$table->string('title',160);
            $table->text('message');$table->timestamp('read_at')->nullable();$table->timestamps();
            $table->index(['user_id','read_at','id']);
        });
        Schema::create('public_contact_inquiries',function(Blueprint $table):void {
            $table->id();$table->string('name',160);$table->string('email',191)->nullable();
            $table->string('phone',25)->nullable();$table->text('message');
            $table->string('status',20)->default('new');$table->timestamps();
            $table->index(['status','created_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('public_contact_inquiries');Schema::dropIfExists('student_notifications'); }
};
