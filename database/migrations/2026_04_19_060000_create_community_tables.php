<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('doubts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 100);
            $table->text('description');
            $table->string('image_url')->nullable();
            $table->json('tags')->nullable();
            $table->unsignedInteger('upvotes_count')->default(0);
            $table->unsignedInteger('replies_count')->default(0);
            $table->boolean('is_solved')->default(false);
            $table->timestamps();

            $table->index(['is_solved', 'created_at']);
        });

        Schema::create('doubt_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doubt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('text');
            $table->string('image_url')->nullable();
            $table->unsignedInteger('upvotes_count')->default(0);
            $table->timestamps();

            $table->index(['doubt_id', 'created_at']);
        });

        Schema::create('community_upvotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->morphs('upvoteable');
            $table->timestamps();

            $table->unique(['user_id', 'upvoteable_type', 'upvoteable_id'], 'community_upvotes_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('community_upvotes');
        Schema::dropIfExists('doubt_replies');
        Schema::dropIfExists('doubts');
    }
};
