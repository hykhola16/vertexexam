<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vini_faq_cache')) {
            return;
        }

        Schema::create('vini_faq_cache', function (Blueprint $table) {
            $table->id();
            $table->string('normalized_query_hash', 64)->unique();
            $table->text('normalized_query')->nullable();
            $table->text('answer');
            $table->string('intent', 50);
            $table->string('answer_basis', 50)->default('rule');
            $table->string('confidence', 20)->default('high');
            $table->boolean('is_active')->default(true);
            $table->integer('hit_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vini_faq_cache');
    }
};
