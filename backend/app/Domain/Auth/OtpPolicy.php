<?php

namespace App\Domain\Auth;

/** Pure policy object; Part 03 implements persistent challenges and rate-limited delivery. */
final readonly class OtpPolicy
{
    public function __construct(
        public int $digits = 6,
        public int $ttlSeconds = 600,
        public int $resendCooldownSeconds = 30,
        public int $maxVerifyAttempts = 5,
    ) {
        if ($digits < 4 || $digits > 8 || $ttlSeconds < 60 || $ttlSeconds > 1800
            || $resendCooldownSeconds < 15 || $maxVerifyAttempts < 1 || $maxVerifyAttempts > 10) {
            throw new \InvalidArgumentException('Unsafe OTP policy configuration.');
        }
    }

    public function hasExpired(int $issuedAt, int $now): bool
    {
        return $now >= $issuedAt + $this->ttlSeconds;
    }

    public function canResend(int $lastSentAt, int $now): bool
    {
        return $now >= $lastSentAt + $this->resendCooldownSeconds;
    }

    public function isLocked(int $wrongAttempts): bool
    {
        return $wrongAttempts >= $this->maxVerifyAttempts;
    }
}
