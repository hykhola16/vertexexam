<?php

namespace Tests\Feature;

use App\Exceptions\GooglePlayBillingException;
use App\Exceptions\GooglePlayRtdnAuthException;
use App\Jobs\ProcessGooglePlayRtdnJob;
use App\Models\GooglePlayRtdnMessage;
use App\Services\Payments\GooglePlayBillingService;
use App\Services\Security\GoogleOidcTokenVerifier;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Mockery\MockInterface;
use Psr\Log\AbstractLogger;
use Tests\TestCase;

class GooglePlayRtdnWebhookTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('google_play.rtdn.enabled', true);
        config()->set('google_play.rtdn.audience', 'https://vertexexam.in/api/google-play/rtdn');
        config()->set('google_play.rtdn.push_service_account', 'vertexexam-rtdn-push@vertex-exam.iam.gserviceaccount.com');
        config()->set('google_play.rtdn.package_name', 'in.vertexexam.app');
        config()->set('google_play.package_name', 'in.vertexexam.app');

        Schema::dropIfExists('google_play_rtdn_messages');
        Schema::create('google_play_rtdn_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('message_id', 191)->unique();
            $table->string('package_name', 190);
            $table->string('notification_category', 80);
            $table->unsignedInteger('notification_type')->nullable();
            $table->string('purchase_token_hash', 64)->nullable()->index();
            $table->text('purchase_token_encrypted')->nullable();
            $table->string('status', 32)->default('received')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->string('last_error', 190)->nullable();
            $table->json('payload');
            $table->timestamps();
        });
    }

    public function test_missing_authorization_returns_401(): void
    {
        $this->postJson('/api/google-play/rtdn', [])
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthorized.');

        $this->assertDatabaseCount('google_play_rtdn_messages', 0);
    }

    public function test_invalid_jwt_returns_401(): void
    {
        $this->bindVerifierException('invalid_jwt');

        $this->postJson('/api/google-play/rtdn', [], $this->authorizationHeader())
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthorized.');
    }

    public function test_wrong_audience_returns_401(): void
    {
        $this->bindVerifierException('invalid_audience');

        $this->postJson('/api/google-play/rtdn', [], $this->authorizationHeader())
            ->assertUnauthorized();
    }

    public function test_wrong_email_returns_401(): void
    {
        $this->bindVerifierException('invalid_email');

        $this->postJson('/api/google-play/rtdn', [], $this->authorizationHeader())
            ->assertUnauthorized();
    }

    public function test_malformed_pubsub_body_returns_400(): void
    {
        $this->bindValidVerifier();

        $this->postJson('/api/google-play/rtdn', [], $this->authorizationHeader())
            ->assertStatus(400)
            ->assertJsonPath('message', 'Invalid RTDN payload.');
    }

    public function test_invalid_base64_returns_400(): void
    {
        $this->bindValidVerifier();

        $this->postJson('/api/google-play/rtdn', [
            'message' => [
                'messageId' => 'invalid-base64-message',
                'data' => '%%%not-base64%%%',
            ],
            'subscription' => 'projects/test-project/subscriptions/google-play-rtdn',
        ], $this->authorizationHeader())
            ->assertStatus(400)
            ->assertJsonPath('message', 'Invalid RTDN payload.');
    }

    public function test_package_mismatch_returns_400(): void
    {
        $this->bindValidVerifier();

        $this->postJson('/api/google-play/rtdn', $this->makePubSubPayload([
            'packageName' => 'com.example.wrong',
            'testNotification' => [
                'version' => '1.0',
            ],
        ], 'package-mismatch-message'), $this->authorizationHeader())
            ->assertStatus(400)
            ->assertJsonPath('message', 'Package name mismatch.');
    }

    public function test_valid_test_notification_returns_204_without_entitlement_changes(): void
    {
        Queue::fake();
        $this->bindValidVerifier();
        $this->bindBillingService()->shouldNotReceive('refreshSubscriptionPurchaseByToken');

        $this->postJson('/api/google-play/rtdn', $this->makePubSubPayload([
            'packageName' => 'in.vertexexam.app',
            'testNotification' => [
                'version' => '1.0',
            ],
        ], 'test-notification-message'), $this->authorizationHeader())
            ->assertNoContent();

        $this->assertDatabaseHas('google_play_rtdn_messages', [
            'message_id' => 'test-notification-message',
            'notification_category' => 'testNotification',
            'status' => 'processed',
        ]);

        Queue::assertNothingPushed();
    }

    public function test_valid_subscription_notification_invokes_billing_refresh(): void
    {
        $this->bindValidVerifier();
        $this->bindBillingService()
            ->shouldReceive('refreshSubscriptionPurchaseByToken')
            ->once()
            ->with('premium_yearly', 'subscription-token-123', 'in.vertexexam.app')
            ->andReturn([
                'skipped' => false,
                'transaction_id' => 44,
                'user_id' => 12,
            ]);

        $this->postJson('/api/google-play/rtdn', $this->makePubSubPayload([
            'packageName' => 'in.vertexexam.app',
            'eventTimeMillis' => (string) now()->getTimestampMs(),
            'subscriptionNotification' => [
                'version' => '1.0',
                'notificationType' => 2,
                'purchaseToken' => 'subscription-token-123',
                'subscriptionId' => 'premium_yearly',
            ],
        ], 'subscription-message-1'), $this->authorizationHeader())
            ->assertNoContent();

        $this->assertDatabaseHas('google_play_rtdn_messages', [
            'message_id' => 'subscription-message-1',
            'notification_category' => 'subscriptionNotification',
            'notification_type' => 2,
            'status' => 'processed',
        ]);
    }

    public function test_duplicate_message_id_is_acknowledged_without_duplicate_processing(): void
    {
        $this->bindValidVerifier();
        $this->bindBillingService()
            ->shouldReceive('refreshSubscriptionPurchaseByToken')
            ->once()
            ->andReturn([
                'skipped' => false,
                'transaction_id' => 21,
                'user_id' => 7,
            ]);

        $payload = $this->makePubSubPayload([
            'packageName' => 'in.vertexexam.app',
            'subscriptionNotification' => [
                'version' => '1.0',
                'notificationType' => 4,
                'purchaseToken' => 'duplicate-token-123',
                'subscriptionId' => 'premium_monthly_129',
            ],
        ], 'duplicate-message-id');

        $this->postJson('/api/google-play/rtdn', $payload, $this->authorizationHeader())
            ->assertNoContent();

        $this->postJson('/api/google-play/rtdn', $payload, $this->authorizationHeader())
            ->assertNoContent();

        $this->assertDatabaseCount('google_play_rtdn_messages', 1);
    }

    public function test_missing_transaction_dispatches_delayed_retry_job(): void
    {
        Queue::fake();
        $this->bindValidVerifier();
        $this->bindBillingService()
            ->shouldReceive('refreshSubscriptionPurchaseByToken')
            ->once()
            ->andReturn([
                'skipped' => true,
                'reason' => 'purchase_not_linked',
            ]);

        $this->postJson('/api/google-play/rtdn', $this->makePubSubPayload([
            'packageName' => 'in.vertexexam.app',
            'subscriptionNotification' => [
                'version' => '1.0',
                'notificationType' => 4,
                'purchaseToken' => 'missing-token-123',
                'subscriptionId' => 'premium_monthly_129',
            ],
        ], 'retry-message-id'), $this->authorizationHeader())
            ->assertNoContent();

        $message = GooglePlayRtdnMessage::query()->where('message_id', 'retry-message-id')->firstOrFail();

        $this->assertSame('retry', $message->status);
        $this->assertSame(1, $message->attempts);
        $this->assertSame('purchase_not_linked', $message->last_error);

        Queue::assertPushed(ProcessGooglePlayRtdnJob::class, function (ProcessGooglePlayRtdnJob $job) use ($message): bool {
            return $job->messageId === $message->id;
        });
    }

    public function test_unknown_notification_type_is_safely_acknowledged(): void
    {
        Queue::fake();
        $this->bindValidVerifier();
        $this->bindBillingService()->shouldNotReceive('refreshSubscriptionPurchaseByToken');

        $this->postJson('/api/google-play/rtdn', $this->makePubSubPayload([
            'packageName' => 'in.vertexexam.app',
            'voidedPurchaseNotification' => [
                'version' => '1.0',
                'purchaseToken' => 'voided-token-123',
                'productType' => 1,
            ],
        ], 'unknown-type-message'), $this->authorizationHeader())
            ->assertNoContent();

        $this->assertDatabaseHas('google_play_rtdn_messages', [
            'message_id' => 'unknown-type-message',
            'notification_category' => 'voidedPurchaseNotification',
            'status' => 'processed',
        ]);
    }

    public function test_service_failure_schedules_retry_job_and_acknowledges_request(): void
    {
        Queue::fake();
        $this->bindValidVerifier();
        $this->bindBillingService()
            ->shouldReceive('refreshSubscriptionPurchaseByToken')
            ->once()
            ->andThrow(new GooglePlayBillingException(
                'google_api_unavailable',
                'Google Play API is temporarily unavailable.',
                503,
            ));

        $this->postJson('/api/google-play/rtdn', $this->makePubSubPayload([
            'packageName' => 'in.vertexexam.app',
            'subscriptionNotification' => [
                'version' => '1.0',
                'notificationType' => 1,
                'purchaseToken' => 'transient-token-123',
                'subscriptionId' => 'premium_half_yearly',
            ],
        ], 'transient-message-id'), $this->authorizationHeader())
            ->assertNoContent();

        $this->assertDatabaseHas('google_play_rtdn_messages', [
            'message_id' => 'transient-message-id',
            'status' => 'retry',
            'last_error' => 'google_api_unavailable',
        ]);

        Queue::assertPushed(ProcessGooglePlayRtdnJob::class);
    }

    public function test_purchase_token_never_appears_in_logs_or_stored_payload(): void
    {
        $logger = new class extends AbstractLogger
        {
            public array $records = [];

            public function withContext(array $context = []): static
            {
                return $this;
            }

            public function shareContext(array $context = []): static
            {
                return $this;
            }

            public function log($level, $message, array $context = []): void
            {
                $this->records[] = [
                    'level' => (string) $level,
                    'message' => (string) $message,
                    'context' => $context,
                ];
            }
        };

        $this->bindValidVerifier();
        $this->bindBillingService()
            ->shouldReceive('refreshSubscriptionPurchaseByToken')
            ->once()
            ->andReturn([
                'skipped' => false,
                'transaction_id' => 9,
                'user_id' => 3,
            ]);

        Log::swap($logger);

        $token = 'super-secret-purchase-token';

        $this->postJson('/api/google-play/rtdn', $this->makePubSubPayload([
            'packageName' => 'in.vertexexam.app',
            'subscriptionNotification' => [
                'version' => '1.0',
                'notificationType' => 2,
                'purchaseToken' => $token,
                'subscriptionId' => 'premium_yearly',
            ],
        ], 'redaction-message-id'), $this->authorizationHeader())
            ->assertNoContent();

        $message = GooglePlayRtdnMessage::query()->where('message_id', 'redaction-message-id')->firstOrFail();

        $this->assertStringNotContainsString($token, json_encode($message->payload, JSON_THROW_ON_ERROR));
        $this->assertSame(hash('sha256', $token), $message->purchase_token_hash);
        $this->assertNotNull($message->purchase_token_encrypted);

        foreach ($logger->records as $record) {
            $serialized = json_encode($record, JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString($token, $serialized);
        }
    }

    protected function bindValidVerifier(): void
    {
        $verifier = Mockery::mock(GoogleOidcTokenVerifier::class);
        $verifier->shouldReceive('verifyPubSubPushToken')
            ->andReturn([
                'iss' => 'https://accounts.google.com',
                'aud' => 'https://vertexexam.in/api/google-play/rtdn',
                'email' => 'vertexexam-rtdn-push@vertex-exam.iam.gserviceaccount.com',
                'email_verified' => true,
                'exp' => now()->addMinute()->timestamp,
            ]);

        $this->app->instance(GoogleOidcTokenVerifier::class, $verifier);
    }

    protected function bindVerifierException(string $reason): void
    {
        $verifier = Mockery::mock(GoogleOidcTokenVerifier::class);
        $verifier->shouldReceive('verifyPubSubPushToken')
            ->andThrow(new GooglePlayRtdnAuthException($reason));

        $this->app->instance(GoogleOidcTokenVerifier::class, $verifier);
    }

    protected function bindBillingService(): MockInterface
    {
        $billingService = Mockery::mock(GooglePlayBillingService::class);
        $this->app->instance(GooglePlayBillingService::class, $billingService);

        return $billingService;
    }

    protected function authorizationHeader(): array
    {
        return [
            'Authorization' => 'Bearer signed-google-jwt',
        ];
    }

    protected function makePubSubPayload(array $payload, string $messageId): array
    {
        return [
            'message' => [
                'messageId' => $messageId,
                'publishTime' => now()->toIso8601String(),
                'data' => base64_encode(json_encode($payload, JSON_THROW_ON_ERROR)),
            ],
            'subscription' => 'projects/test-project/subscriptions/google-play-rtdn',
        ];
    }
}
