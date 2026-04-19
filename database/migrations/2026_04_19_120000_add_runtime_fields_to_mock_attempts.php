<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mock_attempts', function (Blueprint $table) {
            $table->timestamp('paused_at')->nullable()->after('started_at');
            $table->integer('total_paused_seconds')->default(0)->after('time_spent_seconds');
            $table->unsignedTinyInteger('violation_count')->default(0)->after('total_paused_seconds');
        });
    }

    public function down(): void
    {
        Schema::table('mock_attempts', function (Blueprint $table) {
            $table->dropColumn([
                'paused_at',
                'total_paused_seconds',
                'violation_count',
            ]);
        });
    }
};
