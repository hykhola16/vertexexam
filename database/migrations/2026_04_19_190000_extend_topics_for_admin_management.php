<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('topics', function (Blueprint $table) {
            $table->string('difficulty_baseline')->default('medium')->after('sort_order');
            $table->unsignedInteger('display_order')->default(0)->after('difficulty_baseline');
            $table->decimal('priority_score', 8, 2)->default(0)->after('display_order');
            $table->text('notes')->nullable()->after('priority_score');
            $table->boolean('is_active')->default(true)->after('notes');
            $table->boolean('planner_enabled')->default(true)->after('is_active');
            $table->boolean('practice_enabled')->default(true)->after('planner_enabled');
            $table->boolean('revision_enabled')->default(true)->after('practice_enabled');
            $table->boolean('mock_enabled')->default(true)->after('revision_enabled');
        });

        DB::table('topics')->update([
            'display_order' => DB::raw('sort_order'),
        ]);
    }

    public function down(): void
    {
        Schema::table('topics', function (Blueprint $table) {
            $table->dropColumn([
                'difficulty_baseline',
                'display_order',
                'priority_score',
                'notes',
                'is_active',
                'planner_enabled',
                'practice_enabled',
                'revision_enabled',
                'mock_enabled',
            ]);
        });
    }
};
