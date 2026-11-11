<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('website_branding_state', function(Blueprint $table):void {
            $table->unsignedTinyInteger('id')->primary();
            $table->json('draft_json')->nullable();
            $table->json('published_json')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->unsignedInteger('published_version')->default(0);
            $table->timestamps();
        });
        Schema::create('website_branding_versions', function(Blueprint $table):void {
            $table->id();
            $table->unsignedInteger('version')->unique();
            $table->json('snapshot_json');
            $table->foreignId('published_by')->constrained('users');
            $table->string('reason',250);
            $table->timestamp('published_at');
        });
    }
    public function down(): void {
        Schema::dropIfExists('website_branding_versions');
        Schema::dropIfExists('website_branding_state');
    }
};
