<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_activity_logs', function (Blueprint $table) {
            $table->date('activity_date')->nullable()->after('action');
        });

        DB::table('user_activity_logs')
            ->where('action', 'daily_seen')
            ->update([
                'activity_date' => DB::raw('DATE(created_at)'),
            ]);

        $duplicateIds = DB::table('user_activity_logs as logs')
            ->select('logs.id')
            ->joinSub(
                DB::table('user_activity_logs')
                    ->selectRaw('user_id, action, activity_date, MAX(id) as keep_id')
                    ->where('action', 'daily_seen')
                    ->whereNotNull('activity_date')
                    ->groupBy('user_id', 'action', 'activity_date'),
                'dedupe',
                function ($join): void {
                    $join->on('logs.user_id', '=', 'dedupe.user_id')
                        ->on('logs.action', '=', 'dedupe.action')
                        ->on('logs.activity_date', '=', 'dedupe.activity_date')
                        ->whereColumn('logs.id', '<>', 'dedupe.keep_id');
                }
            )
            ->pluck('logs.id');

        if ($duplicateIds->isNotEmpty()) {
            DB::table('user_activity_logs')
                ->whereIn('id', $duplicateIds->all())
                ->delete();
        }

        Schema::table('user_activity_logs', function (Blueprint $table) {
            $table->unique(['user_id', 'action', 'activity_date'], 'user_activity_logs_user_action_date_unique');
        });
    }

    public function down(): void
    {
        Schema::table('user_activity_logs', function (Blueprint $table) {
            $table->dropUnique('user_activity_logs_user_action_date_unique');
            $table->dropColumn('activity_date');
        });
    }
};
