<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Payments\GooglePlayRtdnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GooglePlayRtdnController extends Controller
{
    public function __invoke(Request $request, GooglePlayRtdnService $service): JsonResponse
    {
        $configuredToken = trim((string) config('google_play.rtdn.auth_token', ''));

        if ($configuredToken !== '' && ! hash_equals($configuredToken, $this->providedToken($request))) {
            return response()->json([
                'status' => 'unauthorized',
                'message' => 'Invalid Google Play RTDN auth token.',
            ], 401);
        }

        $result = $service->handle($request->all());
        $statusCode = ($result['should_retry'] ?? false) ? 503 : (($result['processed'] ?? false) ? 200 : 202);

        return response()->json($result, $statusCode);
    }

    protected function providedToken(Request $request): string
    {
        $authorization = trim((string) $request->header('Authorization', ''));

        if ($authorization !== '' && preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
            return trim((string) ($matches[1] ?? ''));
        }

        return trim((string) $request->header('X-Google-Play-RTDN-Token', ''));
    }
}
