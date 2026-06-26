<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxonomy_category_topics', function (Blueprint $table) {
            $table->dropUnique('taxonomy_category_topics_slug_unique');
            $table->unique(['taxonomy_master_topic_id', 'slug'], 'taxonomy_category_topics_master_slug_unique');
        });
    }

    public function down(): void
    {
        Schema::table('taxonomy_category_topics', function (Blueprint $table) {
            $table->dropUnique('taxonomy_category_topics_master_slug_unique');
            $table->unique('slug');
        });
    }
};
