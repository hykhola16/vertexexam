<?php

namespace App\Services\Security;

use App\Exceptions\GooglePlayRtdnAuthException;
use Google\AccessToken\Verify;

class GoogleOidcTokenVerifier
{
    public function __construct(
        protected ?Verify $verifier = null,
    ) {}

    public function verifyPubSubPushToken(
        string $jwt,
        string $expectedAudience,
        string $expectedEmail,
    ): array {
        $normalizedJwt = trim($jwt);
        $normalizedAudience = trim($expectedAudience);
        $normalizedEmail = trim($expectedEmail);

        if ($normalizedJwt === '') {
            throw new GooglePlayRtdnAuthException('missing_bearer_token');
        }

        try {
            $claims = ($this->verifier ?? new Verify)->verifyIdToken(
                $normalizedJwt,
                $normalizedAudience !== '' ? $normalizedAudience : null,
            );
        } catch (\Throwable) {
            throw new GooglePlayRtdnAuthException('invalid_jwt');
        }

        if (! is_array($claims)) {
            throw new GooglePlayRtdnAuthException('invalid_jwt');
        }

        $issuer = trim((string) ($claims['iss'] ?? ''));
        if (! in_array($issuer, ['accounts.google.com', 'https://accounts.google.com'], true)) {
            throw new GooglePlayRtdnAuthException('invalid_issuer');
        }

        if ($normalizedAudience !== '' && trim((string) ($claims['aud'] ?? '')) !== $normalizedAudience) {
            throw new GooglePlayRtdnAuthException('invalid_audience');
        }

        if ($normalizedEmail !== '' && trim((string) ($claims['email'] ?? '')) !== $normalizedEmail) {
            throw new GooglePlayRtdnAuthException('invalid_email');
        }

        if (! $this->isTruthy($claims['email_verified'] ?? false)) {
            throw new GooglePlayRtdnAuthException('email_not_verified');
        }

        $expiresAt = (int) ($claims['exp'] ?? 0);
        if ($expiresAt <= now()->timestamp) {
            throw new GooglePlayRtdnAuthException('token_expired');
        }

        return $claims;
    }

    protected function isTruthy(mixed $value): bool
    {
        return $value === true
            || $value === 1
            || $value === '1'
            || $value === 'true';
    }
}
