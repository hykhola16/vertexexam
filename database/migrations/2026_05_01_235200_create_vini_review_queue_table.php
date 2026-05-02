<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vini_review_queue')) {
            return;
        }

        Schema::create('vini_review_queue', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('request_id', 64)->index();
            $table->string('session_id')->nullable();
            $table->string('query_hash', 64)->index();
            $table->string('message_preview', 100)->nullable();
            $table->text('generated_answer')->nullable();
            $table->string('intent', 50);
            $table->string('confidence', 20)->nullable();
            $table->string('answer_basis', 50)->nullable();
            $table->json('sources')->nullable();
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('admin_notes')->nullable();
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vini_review_queue');
    }
};
