<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** App Builder-only style templates; no published Android payload changes. */
return new class extends Migration {
    public function up():void
    {
        Schema::create('app_builder_style_templates',function(Blueprint $t):void {
            $t->id();
            $t->string('name',60)->unique();
            $t->json('style_json');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
            $t->index(['archived_at','updated_at']);
        });
    }
    public function down():void {Schema::dropIfExists('app_builder_style_templates');}
};
