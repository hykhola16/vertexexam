<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mock_attempt_answers', function (Blueprint $table) {
            $table->unsignedInteger('option_switch_count')->default(0)->after('time_spent_seconds');
            $table->boolean('final_answer_changed')->default(false)->after('option_switch_count');
            $table->boolean('changed_answer_corrected')->default(false)->after('final_answer_changed');
            $table->boolean('was_revisited')->default(false)->after('changed_answer_corrected');
        });
    }

    public function down(): void
    {
        Schema::table('mock_attempt_answers', function (Blueprint $table) {
            $table->dropColumn([
                'option_switch_count',
                'final_answer_changed',
                'changed_answer_corrected',
                'was_revisited',
            ]);
        });
    }
};
