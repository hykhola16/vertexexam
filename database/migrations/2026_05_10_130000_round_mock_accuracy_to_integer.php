<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('taxonomy_mock_attempts')->update([
            'accuracy' => DB::raw('ROUND(COALESCE(accuracy, 0), 0)'),
        ]);

        DB::table('mock_attempts')->update([
            'accuracy' => DB::raw('ROUND(COALESCE(accuracy, 0), 0)'),
        ]);
    }

    public function down(): void
    {
        // Irreversible normalization.
    }
};
