<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up():void
    {
        Schema::create('app_builder_media',function(Blueprint $t):void {
            $t->id();
            $t->string('display_name',100);
            $t->string('private_path',180)->unique();
            $t->string('mime_type',32);
            $t->unsignedInteger('byte_count');
            $t->unsignedInteger('pixel_width');
            $t->unsignedInteger('pixel_height');
            $t->char('sha256',64);
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('archived_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
            $t->index(['archived_at','created_at']);
        });
    }
    public function down():void{Schema::dropIfExists('app_builder_media');}
};
