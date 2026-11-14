<?php
namespace Tests\Unit;

use App\Models\TestAttempt;
use Tests\TestCase;

final class IstAttemptDateTimeTest extends TestCase
{
    public function test_attempt_dates_are_hydrated_as_ist(): void
    {
        config(['app.timezone' => 'Asia/Kolkata']);

        $attempt = new TestAttempt();
        $attempt->setRawAttributes([
            'started_at' => '2026-11-14 09:05:24',
            'deadline_at' => '2026-11-14 10:45:24',
        ]);

        $this->assertSame('Asia/Kolkata', $attempt->started_at->timezoneName);
        $this->assertSame('+05:30', $attempt->started_at->format('P'));
        $this->assertSame(6000.0, $attempt->started_at->diffInSeconds($attempt->deadline_at));
    }
}
