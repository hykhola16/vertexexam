<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->backfillAccuracy('taxonomy_mock_attempts');
        $this->backfillAccuracy('mock_attempts');
    }

    public function down(): void
    {
        // Irreversible data backfill.
    }

    protected function backfillAccuracy(string $table): void
    {
        DB::table($table)->update([
            'accuracy' => DB::raw(
                'CASE
                    WHEN (COALESCE(correct_count, 0) + COALESCE(wrong_count, 0)) > 0
                        THEN ROUND((COALESCE(correct_count, 0) * 100.0) / (COALESCE(correct_count, 0) + COALESCE(wrong_count, 0)), 1)
                    ELSE 0
                END'
            ),
        ]);
    }
};
