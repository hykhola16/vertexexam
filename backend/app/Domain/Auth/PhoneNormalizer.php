<?php

namespace App\Domain\Auth;

/** India-only default +91, no third-party PII lookups. */
final class PhoneNormalizer
{
    public static function indianMobile(string $raw): string
    {
        $normalized = preg_replace('/[\s()\-]/u', '', trim($raw));
        if (! is_string($normalized)) {
            throw new \InvalidArgumentException('Invalid phone number.');
        }
        if (preg_match('/^[6-9][0-9]{9}$/', $normalized)) {
            return '+91'.$normalized;
        }
        if (preg_match('/^(?:\+91|91)[6-9][0-9]{9}$/', $normalized)) {
            return '+91'.substr($normalized, -10);
        }
        throw new \InvalidArgumentException('Expected a valid Indian mobile number.');
    }
}
