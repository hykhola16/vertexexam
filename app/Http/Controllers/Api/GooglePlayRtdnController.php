<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\GooglePlayRtdnAuthException;
use App\Http\Controllers\Controller;
use App\Services\Payments\GooglePlayRtdnService;
use App\Services\Security\GoogleOidcTokenVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class GooglePlayRtdnController extends Controller
{
    public function __invoke(
        Request $request,
        GoogleOidcTokenVerifier $tokenVerifier,
        GooglePlayRtdnService $service,
    ): JsonResponse {
        try {
            $tokenVerifier->verifyPubSubPushToken(
                $this->bearerTokenFrom($request),
                trim((string) config('google_play.rtdn.audience', '')),
                trim((string) config('google_play.rtdn.push_service_account', '')),
            );
        } catch (GooglePlayRtdnAuthException $exception) {
            Log::warning('google_play_rtdn.invalid_auth', [
                'reason' => $exception->getMessage(),
                'path' => $request->path(),
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'message' => 'Unauthorized.',
            ], 401);
        }

        $result = $service->accept($request->all());
        $httpStatus = (int) ($result['http_status'] ?? 204);

        if ($httpStatus === 204) {
            return response()->json(null, 204);
        }

        return response()->json([
            'message' => $result['message'] ?? 'Unable to process RTDN payload.',
        ], $httpStatus);
    }

    protected function bearerTokenFrom(Request $request): string
    {
        $authorization = trim((string) $request->header('Authorization', ''));

        if ($authorization === '' || ! preg_match('/^Bearer\s+(.+)$/i', $authorization, $matches)) {
            throw new GooglePlayRtdnAuthException('missing_authorization_header');
        }

        return trim((string) ($matches[1] ?? ''));
    }
}
