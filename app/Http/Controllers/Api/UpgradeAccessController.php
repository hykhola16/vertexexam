<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\UpgradeLoginTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UpgradeAccessController extends Controller
{
    public function store(Request $request, UpgradeLoginTokenService $upgradeLoginTokenService): JsonResponse
    {
        $data = $request->validate([
            'source' => ['nullable', 'string', 'max:40'],
            'return_url' => ['nullable', 'string', 'max:500'],
        ]);

        $returnUrl = trim((string) ($data['return_url'] ?? ''));
        if ($returnUrl !== '' && ! $this->isAllowedReturnUrl($returnUrl)) {
            throw ValidationException::withMessages([
                'return_url' => ['Return URL must use HTTPS or a registered app scheme.'],
            ]);
        }

        $payload = $upgradeLoginTokenService->issue($request->user(), [
            'source' => $data['source'] ?? 'android',
            'return_url' => $returnUrl !== '' ? $returnUrl : null,
        ]);

        return response()->json([
            'status' => 'ok',
            'upgrade_url' => $payload['upgrade_url'],
            'expires_at' => $payload['expires_at']->toIso8601String(),
        ]);
    }

    protected function isAllowedReturnUrl(string $value): bool
    {
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        if ($scheme === 'https') {
            return true;
        }

        return preg_match('/^[a-z][a-z0-9+.\-]*$/', $scheme) === 1 && $scheme !== 'http';
    }
}
