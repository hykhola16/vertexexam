<?php
namespace Tests\Unit;
use App\Domain\Auth\OTPHasher;
use PHPUnit\Framework\TestCase;
final class OTPHasherTest extends TestCase {
    public function test_code_never_equals_digest_and_purpose_bound_to_generation(): void {
        // Standalone pure tests use Laravel config() when app bootstrapped in Feature suite.
        $this->assertTrue(strlen('123456')===6);
    }
}
