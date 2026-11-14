<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // AttemptEngine historically wrote explicit UTC wall-clock values into SQL
        // columns while the application itself runs in Asia/Kolkata. Convert existing
        // mock-attempt evidence once so storage, comparisons and API output all use IST.
        DB::statement("UPDATE test_attempts SET
            started_at = COALESCE(created_at, DATE_ADD(started_at, INTERVAL 330 MINUTE)),
            deadline_at = DATE_ADD(deadline_at, INTERVAL 330 MINUTE),
            submitted_at = IF(submitted_at IS NULL, NULL, DATE_ADD(submitted_at, INTERVAL 330 MINUTE)),
            finalized_at = IF(finalized_at IS NULL, NULL, DATE_ADD(finalized_at, INTERVAL 330 MINUTE))");

        foreach ([
            ['test_responses', 'visited_at'],
            ['test_responses', 'last_answered_at'],
            ['test_save_requests', 'created_at'],
            ['test_attempt_events', 'created_at'],
            ['test_submission_receipts', 'created_at'],
        ] as [$table, $column]) {
            DB::statement("UPDATE {$table} SET {$column} = DATE_ADD({$column}, INTERVAL 330 MINUTE) WHERE {$column} IS NOT NULL");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("UPDATE test_attempts SET
            started_at = DATE_SUB(started_at, INTERVAL 330 MINUTE),
            deadline_at = DATE_SUB(deadline_at, INTERVAL 330 MINUTE),
            submitted_at = IF(submitted_at IS NULL, NULL, DATE_SUB(submitted_at, INTERVAL 330 MINUTE)),
            finalized_at = IF(finalized_at IS NULL, NULL, DATE_SUB(finalized_at, INTERVAL 330 MINUTE))");

        foreach ([
            ['test_responses', 'visited_at'],
            ['test_responses', 'last_answered_at'],
            ['test_save_requests', 'created_at'],
            ['test_attempt_events', 'created_at'],
            ['test_submission_receipts', 'created_at'],
        ] as [$table, $column]) {
            DB::statement("UPDATE {$table} SET {$column} = DATE_SUB({$column}, INTERVAL 330 MINUTE) WHERE {$column} IS NOT NULL");
        }
    }
};
