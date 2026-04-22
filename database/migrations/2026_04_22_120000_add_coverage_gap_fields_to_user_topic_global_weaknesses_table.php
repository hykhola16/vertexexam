<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_topic_global_weaknesses', function (Blueprint $table) {
            $table->timestamp('last_practice_date')->nullable()->after('final_rank');
            $table->unsignedInteger('total_questions_practiced')->default(0)->after('last_practice_date');
            $table->index(['user_id', 'last_practice_date'], 'utgw_user_last_practice_idx');
        });
    }

    public function down(): void
    {
        Schema::table('user_topic_global_weaknesses', function (Blueprint $table) {
            $table->dropIndex('utgw_user_last_practice_idx');
            $table->dropColumn(['last_practice_date', 'total_questions_practiced']);
        });
    }
};
