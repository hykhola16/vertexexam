<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_health_snapshots', function (Blueprint $table) {
            $table->decimal('current_cpu', 5, 2)->nullable()->after('id');
            $table->decimal('cpu_1min_avg', 5, 2)->nullable()->after('current_cpu');
            $table->decimal('load_average_1min', 8, 2)->nullable()->after('cpu_usage');
        });

        DB::table('system_health_snapshots')
            ->whereNull('current_cpu')
            ->update([
                'current_cpu' => DB::raw('cpu_usage'),
                'cpu_1min_avg' => DB::raw('cpu_usage'),
            ]);
    }

    public function down(): void
    {
        Schema::table('system_health_snapshots', function (Blueprint $table) {
            $table->dropColumn(['current_cpu', 'cpu_1min_avg', 'load_average_1min']);
        });
    }
};
