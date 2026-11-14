<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const COLUMNS = [
        'practice_sessions' => [
            'started_at'=>'NOT NULL','deadline_at'=>'NOT NULL','submitted_at'=>'NULL',
        ],
        'practice_responses' => ['visited_at'=>'NULL'],
        'recovery_sessions' => [
            'started_at'=>'NOT NULL','deadline_at'=>'NOT NULL','submitted_at'=>'NULL',
        ],
        'recovery_responses' => ['visited_at'=>'NULL'],
        'student_concept_recovery_states' => [
            'provisional_at'=>'NULL','verified_at'=>'NULL','last_practice_at'=>'NULL',
        ],
        'recovery_revision_schedules' => ['due_at'=>'NOT NULL','completed_at'=>'NULL'],
    ];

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

        $previous = (string) (DB::selectOne('SELECT @@SESSION.time_zone AS value')->value ?? 'SYSTEM');
        DB::statement("SET time_zone = '+05:30'");
        try {
            foreach (self::COLUMNS as $table => $columns) {
                $definitions=[];
                foreach ($columns as $column => $nullability) {
                    $definitions[]="MODIFY `{$column}` {$type} {$nullability}";
                }
                DB::statement("ALTER TABLE `{$table}` ".implode(', ', $definitions));
            }
        } finally {
            DB::statement('SET time_zone = ?', [$previous]);
        }
    }
};
