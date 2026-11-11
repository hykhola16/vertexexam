<?php
namespace App\Domain\Auth\Contracts;
use App\Domain\Auth\OtpPurpose;
interface OtpDeliveryProvider {
    /** Accepted for asynchronous delivery does not mean delivered. NEVER return the secret code. */
    public function send(string $e164Phone, OtpPurpose $purpose, string $otp): array;
}
