<?php

namespace App\Http\Controllers\Api\V2;

use App\Services\DynamicApp\ReleaseManager;
use App\Services\DynamicApp\ScreenSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Anonymous CDN-safe API: current published schema only, never private entitlements. */
final class DynamicAppPublicController
{
    /** Clients declare their actual installed renderer capabilities, not claimed user entitlements. */
    private function client(Request $request): array
    {
        $data = $request->validate([
            'app_version_code' => 'required|integer|min:1|max:1000000',
            'capabilities' => 'required|string|max:400',
        ]);
        $caps = explode(',', $data['capabilities']);
        if (count($caps) > 20 || count($caps) !== count(array_unique($caps))) {
            throw ValidationException::withMessages(['capabilities' => 'Supply a unique comma-separated native capability list.']);
        }
        foreach ($caps as $cap) {
            if (!in_array($cap, ScreenSchema::capabilities(), true)) {
                throw ValidationException::withMessages(['capabilities' => 'Unknown native renderer capability.']);
            }
        }
        return [(int)$data['app_version_code'], $caps];
    }

    private static function eligible(?object $release, int $versionCode, array $caps): bool
    {
        if (!$release || $versionCode < (int)$release->min_app_version_code) return false;
        $required = json_decode($release->capabilities_json, true, 512, JSON_THROW_ON_ERROR);
        return count(array_diff($required, $caps)) === 0;
    }

    private static function jsonWithEtag(array $data): HttpResponse
    {
        $response = response()->json(['ok' => true, 'data' => $data]);
        $response->headers->set('ETag', '"'.hash('sha256', $response->getContent()).'"');
        $response->headers->set('Cache-Control', 'public, max-age=30, must-revalidate');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        return $response;
    }

    private function manifestBody(?object $release, int $versionCode, array $caps): array
    {
        if (!self::eligible($release, $versionCode, $caps)) {
            return ['available' => false, 'releaseVersion' => null, 'screens' => [],
                'fallback' => 'bundled_native'];
        }
        return ['available' => true, 'releaseVersion' => (int)$release->version,
            'schemaVersion' => 1, 'screens' => [[
                'screenId' => 'HOME', 'path' => '/api/v2/app/screens/HOME?release='.$release->version,
                'sha256' => $release->sha256, 'bytes' => (int)$release->bytes,
                'minAppVersionCode' => (int)$release->min_app_version_code,
                'requiredCapabilities' => json_decode($release->capabilities_json, true, 512, JSON_THROW_ON_ERROR),
            ]], 'fallback' => 'bundled_native'];
    }

    public function manifest(Request $request, ReleaseManager $manager): HttpResponse
    {
        [$version, $caps] = $this->client($request);
        $data = $this->manifestBody($manager->active(), $version, $caps);
        $result = self::jsonWithEtag($data);
        if ($request->header('If-None-Match') === $result->headers->get('ETag')) {
            return response('', 304, ['ETag' => $result->headers->get('ETag'),
                'Cache-Control' => 'public, max-age=30, must-revalidate']);
        }
        return $result;
    }

    public function bootstrap(Request $request, ReleaseManager $manager): HttpResponse
    {
        [$version, $caps] = $this->client($request);
        $data = ['manifest' => $this->manifestBody($manager->active(), $version, $caps),
            'theme' => self::themeTokens(), 'supportedSchemaVersions' => [1]];
        return self::jsonWithEtag($data);
    }

    public function screen(string $screen, Request $request, ReleaseManager $manager): HttpResponse
    {
        abort_unless($screen === 'HOME', 404);
        [$version, $caps] = $this->client($request);
        $request->validate(['release' => 'required|integer|min:1']);
        $release = $manager->active();
        // Never deliver an obsolete release after rollback; request a fresh manifest instead.
        if (!$release || (int)$release->version !== (int)$request->query('release')) {
            return response()->json(['ok' => false, 'error' => 'release_changed',
                'refresh_manifest' => true], 409)->header('Cache-Control', 'no-store');
        }
        if (!self::eligible($release, $version, $caps)) {
            return response()->json(['ok' => false, 'error' => 'incompatible_renderer',
                'fallback' => 'bundled_native'], 409)->header('Cache-Control', 'no-store');
        }
        // Bytes and ETag are based on the EXACT immutable document snapshot.
        if ($request->header('If-None-Match') === '"'.$release->sha256.'"') {
            return response('', 304, ['ETag' => '"'.$release->sha256.'"',
                'Cache-Control' => 'public, max-age=30, must-revalidate']);
        }
        return response($release->document_json, 200, [
            'Content-Type' => 'application/json; charset=utf-8',
            'X-VDAE-SHA256' => $release->sha256,
            'ETag' => '"'.$release->sha256.'"',
            'Cache-Control' => 'public, max-age=30, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function themeTokens(): array
    {
        // Fixed, preapproved theme only. Admin-editable themes are a later phase.
        return ['version' => 1, 'primary' => '#075bbd', 'accent' => '#ff7511',
            'mode' => 'system', 'fontScale' => 'native'];
    }

    public function theme(): JsonResponse
    {
        return response()->json(['ok' => true, 'data' => self::themeTokens()])
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
