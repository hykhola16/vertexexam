<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $this->convert('DATETIME');
    }

    public function down(): void
    {
        $this->convert('TIMESTAMP');
    }

    private function convert(string $type): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        $previous=(string)(DB::selectOne('SELECT @@SESSION.time_zone AS value')->value??'SYSTEM');
        DB::statement("SET time_zone = '+05:30'");
        try {
            DB::statement("ALTER TABLE email_verification_challenges
                MODIFY expires_at {$type} NOT NULL,
                MODIFY consumed_at {$type} NULL");
        } finally {
            DB::statement('SET time_zone = ?',[$previous]);
        }
    }
};
