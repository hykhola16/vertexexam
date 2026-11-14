<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // On MariaDB with explicit_defaults_for_timestamp disabled, the first required
        // TIMESTAMP silently receives ON UPDATE CURRENT_TIMESTAMP. DATETIME preserves
        // the immutable start time and avoids session-timezone conversion surprises.
        DB::statement('ALTER TABLE test_attempts
            MODIFY started_at DATETIME NOT NULL,
            MODIFY deadline_at DATETIME NOT NULL,
            MODIFY submitted_at DATETIME NULL,
            MODIFY finalized_at DATETIME NULL');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE test_attempts
            MODIFY started_at TIMESTAMP NOT NULL,
            MODIFY deadline_at TIMESTAMP NOT NULL,
            MODIFY submitted_at TIMESTAMP NULL,
            MODIFY finalized_at TIMESTAMP NULL');
    }
};
