<?php

namespace Tests\Feature\Api;

use App\Mail\RegistrationOtpMail;
use App\Models\Partner;
use App\Models\RegistrationVerification;
use App\Models\TaxonomyExam;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MobileRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_registration_starts_otp_flow_and_falls_back_to_email(): void
    {
        Mail::fake();
        $exam = $this->createExam();

        $response = $this->postJson('/api/mobile/register', [
            'name' => 'Mobile User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543210',
            'email' => 'mobile@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => true,
        ]);

        $response->assertStatus(202)
            ->assertJsonPath('status', 'otp_sent')
            ->assertJsonPath('verification.channel', 'email')
            ->assertJsonPath('verification.destination', 'mobile@example.com')
            ->assertJsonPath('verification.registration.country_code', '+91');

        Mail::assertSent(RegistrationOtpMail::class, function (RegistrationOtpMail $mail) {
            return $mail->hasTo('mobile@example.com');
        });
    }

    public function test_mobile_registration_can_be_verified_and_returns_a_token(): void
    {
        Mail::fake();
        $exam = $this->createExam();

        $startResponse = $this->postJson('/api/mobile/register', [
            'name' => 'Mobile User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543210',
            'email' => 'mobile@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => true,
        ]);

        $verificationToken = $startResponse->json('verification.verification_token');
        $verification = RegistrationVerification::query()->where('public_token', $verificationToken)->firstOrFail();

        $verification->forceFill([
            'otp_hash' => Hash::make('654321'),
            'otp_expires_at' => now()->addMinutes(10),
        ])->save();

        $this->postJson('/api/mobile/register/verify', [
            'verification_token' => $verificationToken,
            'otp' => '654321',
        ])->assertStatus(201)
            ->assertJsonPath('status', 'verified')
            ->assertJsonPath('user.email', 'mobile@example.com');

        $this->assertDatabaseHas('users', [
            'email' => 'mobile@example.com',
            'phone_country_code' => '+91',
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_type' => 'App\\Models\\User',
        ]);
    }

    public function test_mobile_registration_accepts_partner_referral_code_without_cookie(): void
    {
        Mail::fake();
        $exam = $this->createExam();
        $partner = Partner::query()->create([
            'partner_uid' => 'VEX-PART-100002',
            'name' => 'Mobile Partner',
            'email' => 'mobile-partner@example.com',
            'phone_country_code' => '+91',
            'phone' => '9000000002',
            'normalized_phone' => '919000000002',
            'password' => 'Password@123',
            'referral_code' => 'MOBPART9',
            'status' => 'approved',
        ]);

        $startResponse = $this->postJson('/api/mobile/register', [
            'name' => 'Mobile User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543210',
            'email' => 'mobile@example.com',
            'referral_code' => $partner->referral_code,
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => true,
        ]);

        $verificationToken = $startResponse->json('verification.verification_token');
        $verification = RegistrationVerification::query()->where('public_token', $verificationToken)->firstOrFail();
        $verification->forceFill([
            'otp_hash' => Hash::make('654321'),
            'otp_expires_at' => now()->addMinutes(10),
        ])->save();

        $this->postJson('/api/mobile/register/verify', [
            'verification_token' => $verificationToken,
            'otp' => '654321',
        ])->assertStatus(201)
            ->assertJsonPath('status', 'verified')
            ->assertJsonPath('user.email', 'mobile@example.com');

        $this->assertDatabaseHas('users', [
            'email' => 'mobile@example.com',
            'referred_by_code' => null,
        ]);
        $this->assertDatabaseHas('partner_referred_users', [
            'partner_id' => $partner->id,
            'referral_code' => $partner->referral_code,
        ]);
    }

    public function test_mobile_registration_rejects_a_phone_number_that_is_already_registered(): void
    {
        Mail::fake();
        $exam = $this->createExam();
        User::query()->create([
            'name' => 'Existing Student',
            'email' => 'existing@example.com',
            'phone' => '9876543210',
            'phone_country_code' => '+91',
            'password' => 'Password@123',
        ]);

        $this->postJson('/api/mobile/register', [
            'name' => 'Mobile User',
            'selected_exam_id' => $exam->id,
            'phone' => '+91 9876543210',
            'email' => 'mobile@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => true,
        ])->assertStatus(422)
            ->assertJsonValidationErrors('phone');

        $this->assertDatabaseCount('registration_verifications', 0);
        Mail::assertNothingSent();
    }

    public function test_mobile_registration_verify_returns_validation_error_when_phone_becomes_taken(): void
    {
        Mail::fake();
        $exam = $this->createExam();

        $startResponse = $this->postJson('/api/mobile/register', [
            'name' => 'Mobile User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543210',
            'email' => 'mobile@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => true,
        ]);

        $verificationToken = $startResponse->json('verification.verification_token');
        $verification = RegistrationVerification::query()->where('public_token', $verificationToken)->firstOrFail();

        $verification->forceFill([
            'otp_hash' => Hash::make('654321'),
            'otp_expires_at' => now()->addMinutes(10),
        ])->save();

        User::query()->create([
            'name' => 'Existing Student',
            'email' => 'existing@example.com',
            'phone' => '9876543210',
            'phone_country_code' => '+91',
            'password' => 'Password@123',
        ]);

        $this->postJson('/api/mobile/register/verify', [
            'verification_token' => $verificationToken,
            'otp' => '654321',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('phone');
    }

    protected function createExam(): TaxonomyExam
    {
        return TaxonomyExam::query()->create([
            'name' => 'SSC CGL',
            'slug' => 'ssc-cgl',
            'is_active' => true,
        ]);
    }
}
