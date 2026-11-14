<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
  public function up():void {
    Schema::create('website_cms_state',function(Blueprint $t):void{
      $t->unsignedTinyInteger('id')->primary();
      $t->longText('draft_json')->nullable();
      $t->longText('published_json')->nullable();
      $t->unsignedInteger('revision')->default(0);
      $t->unsignedInteger('published_version')->default(0);
      $t->longText('scheduled_json')->nullable();
      $t->string('schedule_reason',250)->nullable();
      $t->timestamp('scheduled_at')->nullable();
      $t->unsignedBigInteger('scheduled_by')->nullable();
      $t->timestamps();
    });
    Schema::create('website_cms_versions',function(Blueprint $t):void{
      $t->id();$t->unsignedInteger('version')->unique();
      $t->longText('snapshot_json');$t->foreignId('published_by')->constrained('users');
      $t->string('reason',250);$t->timestamp('published_at');
    });
    Schema::create('website_cms_media',function(Blueprint $t):void{
      $t->id();$t->string('path',250)->unique();$t->string('name',180);
      $t->string('mime',30);$t->unsignedInteger('bytes');$t->unsignedSmallInteger('width');
      $t->unsignedSmallInteger('height');$t->string('slot',20);
      $t->foreignId('uploaded_by')->constrained('users');$t->timestamp('archived_at')->nullable();
      $t->timestamps();
    });
  }
  public function down():void {
    Schema::dropIfExists('website_cms_media');
    Schema::dropIfExists('website_cms_versions');
    Schema::dropIfExists('website_cms_state');
  }
};
