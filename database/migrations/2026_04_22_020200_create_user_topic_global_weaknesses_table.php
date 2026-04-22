<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_topic_global_weaknesses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->decimal('global_weakness', 8, 4)->default(0);
            $table->decimal('normalized_weakness', 8, 4)->default(0);
            $table->decimal('evidence', 8, 4)->default(0);
            $table->decimal('recency', 8, 4)->default(0);
            $table->decimal('final_rank', 8, 4)->default(0);
            $table->unsignedInteger('total_questions_seen')->default(0);
            $table->unsignedInteger('observation_count')->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'topic_id']);
            $table->index(['user_id', 'final_rank']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_topic_global_weaknesses');
    }
};
