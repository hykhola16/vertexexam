<?php

namespace Tests\Feature\Api;

use App\Mail\RegistrationOtpMail;
use App\Models\Exam;
use App\Models\RegistrationVerification;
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

    protected function createExam(): Exam
    {
        return Exam::query()->create([
            'name' => 'SSC CGL',
            'slug' => 'ssc-cgl',
            'code' => 'SSC-CGL',
            'status' => 'active',
        ]);
    }
}
