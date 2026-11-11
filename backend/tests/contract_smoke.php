<?php

require_once __DIR__.'/../app/Domain/Auth/OtpPurpose.php';
require_once __DIR__.'/../app/Domain/Auth/OtpPolicy.php';
require_once __DIR__.'/../app/Domain/Auth/PhoneNormalizer.php';

use App\Domain\Auth\OtpPurpose;
use App\Domain\Auth\OtpPolicy;
use App\Domain\Auth\PhoneNormalizer;

function check(bool $condition, string $message): void {
    if (! $condition) { throw new RuntimeException($message); }
}
$policy = new OtpPolicy();
check($policy->digits === 6 && $policy->ttlSeconds === 600, 'OTP defaults');
check(! $policy->hasExpired(1000, 1599), 'Before expiry');
check($policy->hasExpired(1000, 1600), 'Expiry boundary');
check(! $policy->canResend(1000, 1029), 'Before resend');
check($policy->canResend(1000, 1030), 'Resend boundary');
check(! $policy->isLocked(4) && $policy->isLocked(5), 'Wrong attempt threshold');
check(OtpPurpose::Registration->value !== OtpPurpose::Login->value, 'Purpose isolation');
check(PhoneNormalizer::indianMobile('98765 43210') === '+919876543210', 'Indian phone');
check(PhoneNormalizer::indianMobile('+91-9876543210') === '+919876543210', 'Country prefix');
try { PhoneNormalizer::indianMobile('12345'); throw new RuntimeException('Invalid phone accepted'); }
catch (InvalidArgumentException $exception) {}
try { new OtpPolicy(digits: 2); throw new RuntimeException('Unsafe OTP digits accepted'); }
catch (InvalidArgumentException $exception) {}
echo "PASS: 10 OTP/phone purpose and policy contract checks.\n";
