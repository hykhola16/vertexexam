<?php

namespace Tests\Unit;

use App\Exceptions\GooglePlayRtdnAuthException;
use App\Services\Security\GoogleOidcTokenVerifier;
use Google\AccessToken\Verify;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GoogleOidcTokenVerifierTest extends TestCase
{
    #[Test]
    public function it_accepts_valid_google_oidc_claims(): void
    {
        $googleVerifier = Mockery::mock(Verify::class);
        $googleVerifier->shouldReceive('verifyIdToken')
            ->once()
            ->with('signed-jwt', 'https://vertexexam.in/api/google-play/rtdn')
            ->andReturn([
                'iss' => 'https://accounts.google.com',
                'aud' => 'https://vertexexam.in/api/google-play/rtdn',
                'email' => 'vertexexam-rtdn-push@vertex-exam.iam.gserviceaccount.com',
                'email_verified' => true,
                'exp' => now()->addMinute()->timestamp,
            ]);

        $claims = (new GoogleOidcTokenVerifier($googleVerifier))->verifyPubSubPushToken(
            'signed-jwt',
            'https://vertexexam.in/api/google-play/rtdn',
            'vertexexam-rtdn-push@vertex-exam.iam.gserviceaccount.com',
        );

        $this->assertSame('https://accounts.google.com', $claims['iss']);
    }

    #[Test]
    public function it_rejects_wrong_email_claims(): void
    {
        $googleVerifier = Mockery::mock(Verify::class);
        $googleVerifier->shouldReceive('verifyIdToken')
            ->once()
            ->andReturn([
                'iss' => 'https://accounts.google.com',
                'aud' => 'https://vertexexam.in/api/google-play/rtdn',
                'email' => 'wrong-service-account@vertex-exam.iam.gserviceaccount.com',
                'email_verified' => true,
                'exp' => now()->addMinute()->timestamp,
            ]);

        $this->expectException(GooglePlayRtdnAuthException::class);
        $this->expectExceptionMessage('invalid_email');

        (new GoogleOidcTokenVerifier($googleVerifier))->verifyPubSubPushToken(
            'signed-jwt',
            'https://vertexexam.in/api/google-play/rtdn',
            'vertexexam-rtdn-push@vertex-exam.iam.gserviceaccount.com',
        );
    }

    #[Test]
    public function it_wraps_google_verification_failures_as_invalid_jwt(): void
    {
        $googleVerifier = Mockery::mock(Verify::class);
        $googleVerifier->shouldReceive('verifyIdToken')
            ->once()
            ->andThrow(new \RuntimeException('JWT verification failed'));

        $this->expectException(GooglePlayRtdnAuthException::class);
        $this->expectExceptionMessage('invalid_jwt');

        (new GoogleOidcTokenVerifier($googleVerifier))->verifyPubSubPushToken(
            'signed-jwt',
            'https://vertexexam.in/api/google-play/rtdn',
            'vertexexam-rtdn-push@vertex-exam.iam.gserviceaccount.com',
        );
    }
}
