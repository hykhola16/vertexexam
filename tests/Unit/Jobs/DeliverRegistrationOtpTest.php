<?php

namespace Tests\Unit\Jobs;

use App\Jobs\DeliverRegistrationOtp;
use Tests\TestCase;

class DeliverRegistrationOtpTest extends TestCase
{
    public function test_registration_otp_job_uses_expected_retry_policy(): void
    {
        $job = new DeliverRegistrationOtp(42, 'attempt-token');

        $this->assertSame('otp', $job->queue);
        $this->assertSame(3, $job->tries);
        $this->assertSame(35, $job->timeout);
        $this->assertSame(300, $job->uniqueFor);
        $this->assertSame([5, 20, 60], $job->backoff());
        $this->assertSame('registration-otp:42:attempt-token', $job->uniqueId());
    }
}
