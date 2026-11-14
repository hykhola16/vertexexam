<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void
    {
        Schema::create('app_builder_drafts',function(Blueprint $t):void{
            $t->id();$t->string('screen_key',40)->unique();$t->unsignedInteger('revision')->default(0);
            $t->longText('document_json')->nullable();$t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('app_builder_draft_revisions',function(Blueprint $t):void{
            $t->id();$t->string('screen_key',40);$t->unsignedInteger('revision');$t->longText('document_json');
            $t->string('sha256',64);$t->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('note',250)->nullable();$t->timestamp('created_at');
            $t->unique(['screen_key','revision']);$t->index(['screen_key','created_at']);
        });
    }
    public function down():void
    {
        Schema::dropIfExists('app_builder_draft_revisions');
        Schema::dropIfExists('app_builder_drafts');
    }
};
