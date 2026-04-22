<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vini_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->nullable()->constrained()->nullOnDelete();
            $table->string('classification')->default('unknown');
            $table->string('outcome')->default('unknown');
            $table->string('source_layer')->default('unknown');
            $table->string('model_used')->nullable();
            $table->integer('credits_charged')->default(0);
            $table->boolean('cache_hit')->default(false);
            $table->boolean('kb_hit')->default(false);
            $table->string('message_hash', 64);
            $table->string('message_preview', 160)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'classification']);
            $table->index(['source_layer', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vini_logs');
    }
};
