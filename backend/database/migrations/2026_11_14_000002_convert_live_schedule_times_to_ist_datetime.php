<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $previous = (string) (DB::selectOne('SELECT @@SESSION.time_zone AS value')->value ?? 'SYSTEM');
        DB::statement("SET time_zone = '+05:30'");
        try {
            // Conversion under an IST session preserves existing instants as IST
            // wall-clock values and removes implicit ON UPDATE from starts_at.
            DB::statement('ALTER TABLE mock_test_schedules
                MODIFY starts_at DATETIME NOT NULL,
                MODIFY join_closes_at DATETIME NOT NULL,
                MODIFY ends_at DATETIME NOT NULL,
                MODIFY result_releases_at DATETIME NULL');
            DB::statement('ALTER TABLE test_result_live_windows
                MODIFY starts_at DATETIME NOT NULL,
                MODIFY ends_at DATETIME NOT NULL,
                MODIFY result_releases_at DATETIME NULL');
        } finally {
            DB::statement('SET time_zone = ?', [$previous]);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $previous = (string) (DB::selectOne('SELECT @@SESSION.time_zone AS value')->value ?? 'SYSTEM');
        DB::statement("SET time_zone = '+05:30'");
        try {
            DB::statement('ALTER TABLE mock_test_schedules
                MODIFY starts_at TIMESTAMP NOT NULL,
                MODIFY join_closes_at TIMESTAMP NOT NULL,
                MODIFY ends_at TIMESTAMP NOT NULL,
                MODIFY result_releases_at TIMESTAMP NULL');
            DB::statement('ALTER TABLE test_result_live_windows
                MODIFY starts_at TIMESTAMP NOT NULL,
                MODIFY ends_at TIMESTAMP NOT NULL,
                MODIFY result_releases_at TIMESTAMP NULL');
        } finally {
            DB::statement('SET time_zone = ?', [$previous]);
        }
    }
};
