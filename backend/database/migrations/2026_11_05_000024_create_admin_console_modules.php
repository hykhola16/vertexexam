<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up():void {
        Schema::create('support_tickets',function(Blueprint $t):void {
            $t->id();$t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->string('subject',200);$t->text('description');$t->string('status',24)->default('open');
            $t->string('priority',16)->default('normal');$t->text('resolution_note')->nullable();
            $t->timestamp('resolved_at')->nullable();$t->timestamps();$t->index(['status','priority','created_at']);
        });
        Schema::create('site_contents',function(Blueprint $t):void {
            $t->id();$t->string('slug',120)->unique();$t->string('type',24);
            $t->string('status',20)->default('draft');$t->string('title_en',200);$t->string('title_hi',200)->nullable();
            $t->longText('body_en')->nullable();$t->longText('body_hi')->nullable();
            $t->string('meta_description',250)->nullable();$t->unsignedInteger('revision')->default(1);
            $t->timestamp('published_at')->nullable();$t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();$t->index(['type','status']);
        });
        Schema::create('site_content_publications',function(Blueprint $t):void {
            $t->id();$t->foreignId('site_content_id')->constrained('site_contents')->cascadeOnDelete();
            $t->unsignedInteger('version');$t->longText('payload_json');$t->char('payload_sha256',64);
            $t->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('published_at');$t->unique(['site_content_id','version']);
        });
        Schema::create('admin_notices',function(Blueprint $t):void {
            $t->id();$t->string('title',160);$t->text('body');$t->string('severity',12)->default('info');
            $t->boolean('active')->default(true);$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();$t->index(['active','created_at']);
        });
    }
    public function down():void {
        Schema::dropIfExists('admin_notices');Schema::dropIfExists('site_content_publications');Schema::dropIfExists('site_contents');Schema::dropIfExists('support_tickets');
    }
};
