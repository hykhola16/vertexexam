<?php
namespace App\Domain\Auth;
final class OTPHasher {
    public function digest(string $challengeId, int $generation, string $code): string {
        $key=(string)config('app.key');
        if($key==='') throw new \LogicException('APP_KEY required for OTP digest.');
        return hash_hmac('sha256', $challengeId.'|'.$generation.'|'.$code, $key);
    }
    public function matches(string $challengeId,int $generation,string $code,string $digest): bool {
        return hash_equals($digest, $this->digest($challengeId,$generation,$code));
    }
    public function newCode(): string {
        return str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
    }
}
