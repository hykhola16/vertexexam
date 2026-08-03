<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->deduplicateReadinessSnapshots();

        Schema::table('user_activity_logs', function (Blueprint $table) {
            $table->index(['user_id', 'action', 'created_at'], 'ual_user_action_created_idx');
        });

        Schema::table('readiness_snapshots', function (Blueprint $table) {
            $table->unique(['user_id', 'exam_id'], 'readiness_snapshots_user_exam_unique');
        });
    }

    public function down(): void
    {
        Schema::table('readiness_snapshots', function (Blueprint $table) {
            $table->dropUnique('readiness_snapshots_user_exam_unique');
        });

        Schema::table('user_activity_logs', function (Blueprint $table) {
            $table->dropIndex('ual_user_action_created_idx');
        });
    }

    private function deduplicateReadinessSnapshots(): void
    {
        $duplicateGroups = DB::table('readiness_snapshots')
            ->select('user_id', 'exam_id', DB::raw('MAX(id) as keep_id'))
            ->whereNotNull('exam_id')
            ->groupBy('user_id', 'exam_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicateGroups as $group) {
            DB::table('readiness_snapshots')
                ->where('user_id', $group->user_id)
                ->where('exam_id', $group->exam_id)
                ->where('id', '!=', $group->keep_id)
                ->delete();
        }
    }
};
