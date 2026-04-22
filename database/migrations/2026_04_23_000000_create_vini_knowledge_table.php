<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vini_knowledge', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title')->nullable();
            $table->text('question')->nullable();
            $table->longText('answer');
            $table->string('category')->default('exam');
            $table->json('tags')->nullable();
            $table->text('search_text')->nullable();
            $table->integer('priority')->default(0);
            $table->boolean('is_active')->default(true);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'category']);
            $table->index(['exam_id', 'subject_id', 'topic_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vini_knowledge');
    }
};
