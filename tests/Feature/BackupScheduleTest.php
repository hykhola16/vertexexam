<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class BackupScheduleTest extends TestCase
{
    public function test_full_backup_schedule_uses_boolean_flag_without_value_assignment(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($scheduledEvent) => str_contains((string) $scheduledEvent->command, 'backups:create-full-system'));

        $this->assertNotNull($event);
        $this->assertStringContainsString(
            'backups:create-full-system --scheduled --label="Daily automated backup"',
            (string) $event->command
        );
        $this->assertStringNotContainsString('--scheduled="1"', (string) $event->command);
    }
}
