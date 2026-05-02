<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vini_test_queries')) {
            return;
        }

        Schema::create('vini_test_queries', function (Blueprint $table) {
            $table->id();
            $table->text('query');
            $table->string('expected_intent', 50);
            $table->boolean('expected_grounding')->default(false);
            $table->string('language', 20)->default('hinglish');
            $table->json('tags')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vini_test_queries');
    }
};
