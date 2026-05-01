<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Services\PlatformSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class PublicConfigController extends Controller
{
    public function __invoke(PlatformSettingsService $platformSettings): JsonResponse
    {
        $startedAt = microtime(true);
        $payload = [
            'branding' => $platformSettings->publicBranding(),
            'register' => [
                'exams' => Exam::query()
                    ->where('status', 'active')
                    ->orderBy('name')
                    ->get(['id', 'name']),
                'default_country_code' => '+91',
                'default_country_label' => 'India (+91)',
                'terms_url' => route('legal.terms'),
                'privacy_url' => route('legal.privacy'),
                'resend_cooldown_seconds' => 30,
            ],
        ];

        if (app()->isLocal()) {
            Log::info('perf.public.platform_config', [
                'ms' => round((microtime(true) - $startedAt) * 1000, 2),
                'payload_bytes' => strlen((string) json_encode($payload)),
            ]);
        }

        return response()->json($payload);
    }
}
