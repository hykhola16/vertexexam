<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxonomy_user_category_progresses', function (Blueprint $table) {
            $table->index(['user_id', 'taxonomy_category_topic_id'], 'tucp_user_category_idx');
        });
    }

    public function down(): void
    {
        Schema::table('taxonomy_user_category_progresses', function (Blueprint $table) {
            $table->dropIndex('tucp_user_category_idx');
        });
    }
};
