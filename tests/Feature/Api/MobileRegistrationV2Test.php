<?php

namespace Tests\Feature\Api;

use App\Jobs\DeliverRegistrationOtp;
use App\Mail\RegistrationOtpMail;
use App\Models\RegistrationVerification;
use App\Models\SystemSetting;
use App\Models\TaxonomyExam;
use App\Models\WhatsAppLog;
use App\Services\RegistrationVerificationService;
use App\Services\WhatsApp\WhatsAppManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\TestCase;

class MobileRegistrationV2Test extends TestCase
{
    use RefreshDatabase;

    public function test_v2_mobile_registration_returns_pending_without_sending_otp_synchronously(): void
    {
        Queue::fake();
        Mail::fake();
        $exam = $this->createExam();

        $response = $this->withHeaders([
            'X-Request-ID' => 'register-v2-001',
        ])->postJson('/api/v2/mobile/register', [
            'name' => 'Mobile User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543210',
            'email' => 'mobile@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => true,
        ]);

        $response->assertStatus(202)
            ->assertJsonPath('status', 'otp_delivery_pending')
            ->assertJsonPath('verification.delivery_status', 'queued')
            ->assertJsonPath('verification.channel', null)
            ->assertJsonPath('verification.destination', null)
            ->assertJsonPath('verification.registration.country_code', '+91');

        $this->assertDatabaseHas('registration_verifications', [
            'email' => 'mobile@example.com',
            'delivery_status' => 'queued',
        ]);

        Mail::assertNothingSent();
        Queue::assertPushed(DeliverRegistrationOtp::class, 1);
    }

    public function test_v2_mobile_registration_requires_student_to_choose_an_exam(): void
    {
        Queue::fake();
        Mail::fake();
        $this->createExam();

        $response = $this->postJson('/api/v2/mobile/register', [
            'name' => 'Mobile User',
            'selected_exam_id' => '',
            'phone' => '9876543210',
            'email' => 'mobile@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => true,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['selected_exam_id']);

        $this->assertDatabaseCount('registration_verifications', 0);
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_v2_mobile_registration_reuses_the_same_verification_for_duplicate_request_ids(): void
    {
        Queue::fake();
        $exam = $this->createExam();
        $payload = [
            'name' => 'Mobile User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543210',
            'email' => 'mobile@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => true,
        ];

        $first = $this->withHeaders(['X-Request-ID' => 'register-v2-dup-1'])
            ->postJson('/api/v2/mobile/register', $payload);
        $second = $this->withHeaders(['X-Request-ID' => 'register-v2-dup-1'])
            ->postJson('/api/v2/mobile/register', $payload);

        $first->assertStatus(202);
        $second->assertStatus(202);
        $this->assertSame(
            $first->json('verification.verification_token'),
            $second->json('verification.verification_token')
        );
        $this->assertDatabaseCount('registration_verifications', 1);
        Queue::assertPushed(DeliverRegistrationOtp::class, 1);
    }

    public function test_v2_queued_delivery_falls_back_to_email_and_hashes_the_same_otp(): void
    {
        Queue::fake();
        Mail::fake();
        $exam = $this->createExam();

        $response = $this->withHeaders([
            'X-Request-ID' => 'register-v2-email-1',
        ])->postJson('/api/v2/mobile/register', [
            'name' => 'Mobile User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543210',
            'email' => 'mobile@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => true,
        ]);

        $verification = RegistrationVerification::query()
            ->where('public_token', $response->json('verification.verification_token'))
            ->firstOrFail();

        app(RegistrationVerificationService::class)->deliverQueuedOtp(
            $verification->id,
            (string) $verification->delivery_attempt_token,
        );

        $verification->refresh();

        $this->assertSame('sent_email', $verification->delivery_status);
        $this->assertSame('email', $verification->delivery_channel);
        $this->assertNotNull($verification->otp_hash);
        $this->assertNotNull($verification->otp_expires_at);

        $sentOtp = null;

        Mail::assertSent(RegistrationOtpMail::class, function (RegistrationOtpMail $mail) use (&$sentOtp) {
            $sentOtp = (fn () => $this->otp)->call($mail);

            return $mail->hasTo('mobile@example.com');
        });

        $this->assertNotNull($sentOtp);
        $this->assertTrue(Hash::check((string) $sentOtp, (string) $verification->otp_hash));
    }

    public function test_v2_queued_delivery_skips_email_when_whatsapp_succeeds(): void
    {
        Queue::fake();
        Mail::fake();
        $exam = $this->createExam();

        $response = $this->withHeaders([
            'X-Request-ID' => 'register-v2-wa-1',
        ])->postJson('/api/v2/mobile/register', [
            'name' => 'Mobile User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543210',
            'email' => 'mobile@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => true,
        ]);

        $verification = RegistrationVerification::query()
            ->where('public_token', $response->json('verification.verification_token'))
            ->firstOrFail();

        $whatsAppManager = Mockery::mock(WhatsAppManager::class);
        $whatsAppManager->shouldReceive('sendRegistrationOtp')
            ->once()
            ->andReturn(WhatsAppLog::make([
                'status' => 'sent',
            ]));
        $this->instance(WhatsAppManager::class, $whatsAppManager);

        app(RegistrationVerificationService::class)->deliverQueuedOtp(
            $verification->id,
            (string) $verification->delivery_attempt_token,
        );

        $verification->refresh();

        $this->assertSame('sent_whatsapp', $verification->delivery_status);
        $this->assertSame('whatsapp', $verification->delivery_channel);
        Mail::assertNothingSent();
    }

    public function test_v2_pending_delivery_cannot_be_verified(): void
    {
        Queue::fake();
        $exam = $this->createExam();

        $response = $this->withHeaders([
            'X-Request-ID' => 'register-v2-pending-1',
        ])->postJson('/api/v2/mobile/register', [
            'name' => 'Mobile User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543210',
            'email' => 'mobile@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => true,
        ]);

        $this->postJson('/api/v2/mobile/register/verify', [
            'verification_token' => $response->json('verification.verification_token'),
            'otp' => '123456',
        ])->assertStatus(422)
            ->assertJsonValidationErrors('otp');
    }

    public function test_old_delivery_job_cannot_overwrite_a_newer_resend_attempt(): void
    {
        Queue::fake();
        $exam = $this->createExam();

        $response = $this->withHeaders([
            'X-Request-ID' => 'register-v2-resend-1',
        ])->postJson('/api/v2/mobile/register', [
            'name' => 'Mobile User',
            'selected_exam_id' => $exam->id,
            'phone' => '9876543210',
            'email' => 'mobile@example.com',
            'password' => 'Password@123',
            'password_confirmation' => 'Password@123',
            'accepted_legal' => true,
        ]);

        $verification = RegistrationVerification::query()
            ->where('public_token', $response->json('verification.verification_token'))
            ->firstOrFail();
        $oldAttemptToken = (string) $verification->delivery_attempt_token;

        $verification->forceFill([
            'resend_available_at' => now()->subSecond(),
        ])->save();

        app(RegistrationVerificationService::class)->resendQueued($verification->fresh());

        $verification->refresh();

        $this->assertNotSame($oldAttemptToken, (string) $verification->delivery_attempt_token);

        app(RegistrationVerificationService::class)->deliverQueuedOtp(
            $verification->id,
            $oldAttemptToken,
        );

        $verification->refresh();

        $this->assertSame('queued', $verification->delivery_status);
        $this->assertNotSame($oldAttemptToken, (string) $verification->delivery_attempt_token);
    }

    public function test_registration_otp_payload_is_redacted_in_database_logs(): void
    {
        Http::fake([
            'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/' => Http::response([
                'request_id' => 'msg91-request-otp-1',
            ], 200),
        ]);

        SystemSetting::query()->create([
            'group' => 'platform_settings',
            'key' => 'platform_settings.whatsapp',
            'value' => [
                'active_provider' => 'msg91',
                'meta_enabled' => false,
                'meta_access_token' => '',
                'meta_phone_number_id' => '',
                'meta_business_account_id' => '',
                'meta_verify_token' => '',
                'meta_graph_version' => 'v23.0',
                'template_language' => 'en_US',
                'meta_template_namespace' => '',
                'msg91_enabled' => true,
                'msg91_auth_key' => 'msg91-auth-key',
                'msg91_sender_id' => '919466496664',
                'msg91_endpoint' => 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
                'msg91_template_ids' => [
                    'vertex_otp_register' => '',
                    'vertex_result_ready' => '',
                    'vertex_trial_ending' => '',
                    'vertex_plan_expiry' => '',
                    'vertex_payment_success' => '',
                    'vertex_admin_notice' => '',
                ],
            ],
        ]);

        config([
            'services.whatsapp.msg91.enabled' => true,
            'services.msg91.authkey' => 'msg91-auth-key',
            'services.msg91.number' => '919466496664',
            'services.msg91.endpoint' => 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
            'services.msg91.timeout' => 20,
        ]);

        $log = app(WhatsAppManager::class)->sendRegistrationOtp('918053340645', '123456', [
            'event' => 'registration_otp',
            'request_id' => 'otp-log-1',
            'verification_token' => 'should-not-be-stored',
        ]);

        $storedLog = WhatsAppLog::query()->findOrFail($log->id);
        $serializedRequest = json_encode($storedLog->request_payload);
        $serializedContext = json_encode($storedLog->context);

        $this->assertStringNotContainsString('123456', (string) $serializedRequest);
        $this->assertStringNotContainsString('should-not-be-stored', (string) $serializedContext);
        $this->assertSame('otp-log-1', data_get($storedLog->context, 'request_id'));

        Http::assertSent(function (Request $request) {
            return data_get($request->data(), 'payload.template.to_and_components.0.components.body_1.value') === '123456';
        });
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
