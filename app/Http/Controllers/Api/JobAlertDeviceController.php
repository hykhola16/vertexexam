<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Jobs\PauseJobNotificationsRequest;
use App\Http\Requests\Jobs\RegisterJobNotificationDeviceRequest;
use App\Http\Requests\Jobs\UpdateJobNotificationPreferencesRequest;
use App\Services\Jobs\JobNotificationDeviceService;
use App\Services\Jobs\JobNotificationPreferenceService;
use App\Services\Jobs\JobsPublicPortalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class JobAlertDeviceController extends Controller
{
    public function __construct(
        private readonly JobNotificationDeviceService $deviceService,
        private readonly JobNotificationPreferenceService $preferenceService,
        private readonly JobsPublicPortalService $publicPortalService,
    ) {
    }

    public function options(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Mobile jobs alert options loaded.',
            'data' => [
                'options' => $this->publicPortalService->buildAlertPreferenceOptions(),
                'meta' => [
                    'jobs_alerts_enabled' => (bool) config('jobs_alerts.enabled'),
                    'mobile_push_enabled' => (bool) config('jobs_alerts.mobile_push_enabled'),
                    'manage_url' => route('jobs.alerts.manage'),
                ],
            ],
        ]);
    }

    public function register(RegisterJobNotificationDeviceRequest $request): JsonResponse
    {
        $registered = $this->deviceService->register($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Mobile jobs alert device registered.',
            'data' => [
                'device' => $this->deviceService->serializeForClient($registered['device'], $registered['device_secret']),
                'preferences' => $this->preferenceService->summarize($registered['device']->fresh('preferences')),
            ],
        ]);
    }

    public function show(Request $request, string $publicId): JsonResponse
    {
        $device = $this->deviceService->authorize(
            $publicId,
            trim((string) ($request->query('device_secret') ?: $request->header('X-Job-Alert-Device-Secret')))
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

        return response()->json([
            'success' => true,
            'message' => 'Mobile jobs alert device loaded.',
            'data' => [
                'device' => $this->deviceService->serializeForClient($device),
                'preferences' => $this->preferenceService->summarize($device->fresh('preferences')),
                'options' => $this->publicPortalService->buildAlertPreferenceOptions(),
                'meta' => [
                    'jobs_alerts_enabled' => (bool) config('jobs_alerts.enabled'),
                    'mobile_push_enabled' => (bool) config('jobs_alerts.mobile_push_enabled'),
                    'manage_url' => route('jobs.alerts.manage'),
                ],
            ],
        ]);
    }

    public function updatePreferences(UpdateJobNotificationPreferencesRequest $request, string $publicId): JsonResponse
    {
        $device = $this->deviceService->authorize($publicId, $request->string('device_secret')->toString());

        if (! $device) {
            return response()->json([
                'success' => false,
                'message' => 'This device could not be authorized.',
                'errors' => [
                    'device' => ['Unauthorized device preferences request.'],
                ],
            ], 403);
        }

        $validated = $request->validated();
        $validated['public_id'] = $publicId;
        $preferences = $this->preferenceService->sync($device, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Mobile jobs alert preferences saved.',
            'data' => [
                'device' => $this->deviceService->serializeForClient($device->fresh()),
                'preferences' => $preferences,
            ],
        ]);
    }

    public function pause(PauseJobNotificationsRequest $request, string $publicId): JsonResponse
    {
        $device = $this->deviceService->authorize($publicId, $request->string('device_secret')->toString());

        if (! $device) {
            return response()->json([
                'success' => false,
                'message' => 'This device could not be authorized.',
                'errors' => [
                    'device' => ['Unauthorized device pause request.'],
                ],
            ], 403);
        }

        $device = $this->deviceService->pause($device);

        return response()->json([
            'success' => true,
            'message' => 'Mobile jobs alerts paused.',
            'data' => [
                'device' => $this->deviceService->serializeForClient($device),
            ],
        ]);
    }

    public function resume(PauseJobNotificationsRequest $request, string $publicId): JsonResponse
    {
        $device = $this->deviceService->authorize($publicId, $request->string('device_secret')->toString());

        if (! $device) {
            return response()->json([
                'success' => false,
                'message' => 'This device could not be authorized.',
                'errors' => [
                    'device' => ['Unauthorized device resume request.'],
                ],
            ], 403);
        }

        $device = $this->deviceService->resume($device);

        return response()->json([
            'success' => true,
            'message' => 'Mobile jobs alerts resumed.',
            'data' => [
                'device' => $this->deviceService->serializeForClient($device),
            ],
        ]);
    }

    public function destroy(PauseJobNotificationsRequest $request, string $publicId): JsonResponse
    {
        $device = $this->deviceService->authorize($publicId, $request->string('device_secret')->toString());

        if (! $device) {
            return response()->json([
                'success' => false,
                'message' => 'This device could not be authorized.',
                'errors' => [
                    'device' => ['Unauthorized device delete request.'],
                ],
            ], 403);
        }

        $this->deviceService->deactivate($device, 'mobile_device_deleted');

        return response()->json([
            'success' => true,
            'message' => 'Mobile jobs alert device removed.',
            'data' => null,
        ]);
    }
}
