<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ExamCatalogBridgeService;
use App\Services\PlatformSettingsService;
use Illuminate\Http\JsonResponse;

class PublicConfigController extends Controller
{
    public function __invoke(PlatformSettingsService $platformSettings, ExamCatalogBridgeService $examCatalogBridge): JsonResponse
    {
        $payload = [
            'branding' => $platformSettings->publicBranding(),
            'register' => [
                'exams' => $examCatalogBridge->activeExams()
                    ->map(fn ($exam) => [
                        'id' => $exam->id,
                        'name' => $exam->name,
                    ])
                    ->values(),
                'default_country_code' => '+91',
                'default_country_label' => 'India (+91)',
                'terms_url' => route('legal.terms'),
                'privacy_url' => route('legal.privacy'),
                'resend_cooldown_seconds' => 30,
            ],
        ];

        return response()->json($payload);
    }
}
