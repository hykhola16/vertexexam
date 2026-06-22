<?php

namespace App\Http\Controllers;

use App\Http\Requests\Jobs\UpdateJobNotificationPreferencesRequest;
use App\Services\Jobs\JobNotificationDeviceService;
use App\Services\Jobs\JobNotificationPreferenceService;
use App\Services\Jobs\JobsPublicPortalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JobAlertPreferenceController extends Controller
{
    public function __construct(
        private readonly JobNotificationDeviceService $deviceService,
        private readonly JobNotificationPreferenceService $preferenceService,
        private readonly JobsPublicPortalService $publicPortalService,
    ) {
    }

    public function show(Request $request): JsonResponse
    {
        $device = $this->authorizedDevice($request);

        if (! $device) {
            return response()->json([
                'success' => false,
                'message' => 'This device could not be authorized.',
                'errors' => [
                    'device' => ['Unauthorized device preferences request.'],
                ],
            ], 403);
        }

        return response()->json([
            'success' => true,
            'message' => 'Jobs alert preferences loaded.',
            'data' => [
                'device' => $this->deviceService->serializeForClient($device),
                'preferences' => $this->preferenceService->summarize($device->fresh('preferences')),
                'options' => $this->publicPortalService->buildAlertPreferenceOptions(),
            ],
        ]);
    }

    public function update(UpdateJobNotificationPreferencesRequest $request): JsonResponse
    {
        $device = $this->deviceService->authorize(
            $request->string('public_id')->toString(),
            $request->string('device_secret')->toString()
        );

        if (! $device) {
            return response()->json([
                'success' => false,
                'message' => 'This device could not be authorized.',
                'errors' => [
                    'device' => ['Unauthorized device preferences request.'],
                ],
            ], 403);
        }

        $preferences = $this->preferenceService->sync($device, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Jobs alert preferences saved.',
            'data' => [
                'device' => $this->deviceService->serializeForClient($device->fresh()),
                'preferences' => $preferences,
            ],
        ]);
    }

    public function options(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Jobs alert options loaded.',
            'data' => $this->publicPortalService->buildAlertPreferenceOptions(),
        ]);
    }

    private function authorizedDevice(Request $request)
    {
        return $this->deviceService->authorize(
            trim((string) ($request->query('public_id') ?: $request->header('X-Job-Alert-Device-Id'))),
            trim((string) ($request->query('device_secret') ?: $request->header('X-Job-Alert-Device-Secret')))
        );
    }
}
