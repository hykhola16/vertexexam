<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Services\DynamicApp\ReleaseManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API for the future Visual Builder; no raw executable configuration or JS is accepted. */
final class DynamicAppController
{
    private static function output(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['ok' => true, 'data' => $data], $status)
            ->header('Cache-Control', 'private, no-store');
    }

    public function index(ReleaseManager $manager): JsonResponse
    {
        return self::output($manager->screens());
    }

    public function show(string $screen, ReleaseManager $manager): JsonResponse
    {
        return self::output($manager->screen($screen));
    }

    public function revision(int $revision, ReleaseManager $manager): JsonResponse
    {
        return self::output($manager->draftRevision($revision));
    }

    public function validateDocument(Request $request, ReleaseManager $manager): JsonResponse
    {
        $data = $request->validate(['document' => 'required|array']);
        return self::output($manager->validateDraft($data['document']));
    }

    public function draft(string $screen, Request $request, ReleaseManager $manager): JsonResponse
    {
        abort_unless($screen === 'HOME', 404);
        $data = $request->validate([
            'expected_revision' => 'required|integer|min:0',
            'document' => 'required|array',
            'note' => 'sometimes|nullable|string|max:250',
        ]);
        return self::output($manager->saveDraft($data['document'], (int)$data['expected_revision'],
            (int)$request->user()->id, $data['note'] ?? null,
            $request->attributes->get('request_id')));
    }

    public function publish(Request $request, ReleaseManager $manager): JsonResponse
    {
        $data = $request->validate([
            'expected_revision' => 'required|integer|min:1',
            'expected_active_version' => 'required|integer|min:0',
            'reason' => 'required|string|min:8|max:250',
        ]);
        return self::output($manager->publish((int)$data['expected_revision'],
            (int)$data['expected_active_version'], (int)$request->user()->id, $data['reason'],
            $request->attributes->get('request_id')));
    }

    public function rollback(Request $request, ReleaseManager $manager): JsonResponse
    {
        $data = $request->validate([
            'source_version' => 'required|integer|min:1',
            'expected_active_version' => 'required|integer|min:1',
            'reason' => 'required|string|min:8|max:250',
        ]);
        return self::output($manager->rollback((int)$data['source_version'],
            (int)$data['expected_active_version'], (int)$request->user()->id, $data['reason'],
            $request->attributes->get('request_id')));
    }

    public function releases(ReleaseManager $manager): JsonResponse
    {
        return self::output($manager->releases());
    }

    /** Server-side delivery facts only. Device adoption cannot be inferred without device telemetry. */
    public function diagnostics(ReleaseManager $manager): JsonResponse
    {
        $active = $manager->active();
        return self::output([
            'homePublished' => $active !== null,
            'activeReleaseVersion' => $active ? (int)$active->version : null,
            'sha256' => $active?->sha256,
            'minAppVersionCode' => $active ? (int)$active->min_app_version_code : null,
            'delivery' => 'HTTPS manifest polling, HOME only; Android build must opt in',
            'clientTelemetry' => 'not_collected',
            'nativeVerified' => false, // updated ONLY after documented real device QA, not on publish
        ]);
    }
}
