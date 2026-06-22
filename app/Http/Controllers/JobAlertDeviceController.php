<?php

namespace App\Http\Controllers;

use App\Http\Requests\Jobs\PauseJobNotificationsRequest;
use App\Http\Requests\Jobs\RegisterJobNotificationDeviceRequest;
use App\Http\Requests\Jobs\SubscribeWebPushRequest;
use App\Services\Jobs\JobNotificationDeviceService;
use App\Services\Jobs\JobNotificationPreferenceService;
use App\Services\Jobs\JobsPublicPortalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class JobAlertDeviceController extends Controller
{
    public function __construct(
        private readonly JobNotificationDeviceService $deviceService,
        private readonly JobNotificationPreferenceService $preferenceService,
        private readonly JobsPublicPortalService $publicPortalService,
    ) {
    }

    public function manage(Request $request): View
    {
        return view('jobs.alerts.manage', [
            'alertOptions' => $this->publicPortalService->buildAlertPreferenceOptions(),
            'jobsAlertsEnabled' => (bool) config('jobs_alerts.enabled'),
            'jobsWebPushEnabled' => (bool) config('jobs_alerts.web_push_enabled'),
            'jobsAlertsPublicKey' => (string) config('jobs_alerts.web_push.public_key', ''),
            'jobsAlertsServiceWorker' => (string) config('jobs_alerts.web_push.service_worker_path', '/jobs-alerts-sw.js'),
            'jobsAlertPrefill' => [
                'recruitment_id' => $request->integer('recruitment_id') ?: null,
                'organization' => trim((string) $request->query('organization', '')) ?: null,
                'department' => trim((string) $request->query('department', '')) ?: null,
                'state' => trim((string) $request->query('state', '')) ?: null,
                'category' => trim((string) $request->query('category', '')) ?: null,
                'exam' => trim((string) $request->query('exam', '')) ?: null,
                'event_type' => trim((string) $request->query('event_type', '')) ?: null,
            ],
            'jobsAppLinks' => $this->publicPortalService->appLinks(),
        ]);
    }

    public function register(RegisterJobNotificationDeviceRequest $request): JsonResponse
    {
        $registered = $this->deviceService->register($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Device registered for jobs alerts.',
            'data' => [
                'device' => $this->deviceService->serializeForClient($registered['device'], $registered['device_secret']),
                'preferences' => $this->preferenceService->summarize($registered['device']->fresh('preferences')),
            ],
        ]);
    }

    public function subscribeWeb(SubscribeWebPushRequest $request): JsonResponse
    {
        $registered = $this->deviceService->register($request->registrationPayload());

        return response()->json([
            'success' => true,
            'message' => 'Browser alerts enabled on this device.',
            'data' => [
                'device' => $this->deviceService->serializeForClient($registered['device'], $registered['device_secret']),
                'preferences' => $this->preferenceService->summarize($registered['device']->fresh('preferences')),
            ],
        ]);
    }

    public function unsubscribeWeb(PauseJobNotificationsRequest $request): JsonResponse
    {
        $device = $this->authorizedDevice($request);

        if (! $device) {
            return $this->unauthorizedResponse();
        }

        $this->deviceService->deactivate($device, 'web_unsubscribe');

        return response()->json([
            'success' => true,
            'message' => 'Browser alerts removed from this device.',
            'data' => null,
        ]);
    }

    public function pause(PauseJobNotificationsRequest $request): JsonResponse
    {
        $device = $this->authorizedDevice($request);

        if (! $device) {
            return $this->unauthorizedResponse();
        }

        $device = $this->deviceService->pause($device);

        return response()->json([
            'success' => true,
            'message' => 'Job alerts paused on this device.',
            'data' => [
                'device' => $this->deviceService->serializeForClient($device),
            ],
        ]);
    }

    public function resume(PauseJobNotificationsRequest $request): JsonResponse
    {
        $device = $this->authorizedDevice($request);

        if (! $device) {
            return $this->unauthorizedResponse();
        }

        $device = $this->deviceService->resume($device);

        return response()->json([
            'success' => true,
            'message' => 'Job alerts resumed on this device.',
            'data' => [
                'device' => $this->deviceService->serializeForClient($device),
            ],
        ]);
    }

    public function destroy(PauseJobNotificationsRequest $request): JsonResponse
    {
        $device = $this->authorizedDevice($request);

        if (! $device) {
            return $this->unauthorizedResponse();
        }

        $this->deviceService->deactivate($device, 'device_deleted');

        return response()->json([
            'success' => true,
            'message' => 'This device has been removed from jobs alerts.',
            'data' => null,
        ]);
    }

    private function authorizedDevice(Request $request)
    {
        return $this->deviceService->authorize(
            trim((string) ($request->input('public_id') ?: $request->header('X-Job-Alert-Device-Id'))),
            trim((string) ($request->input('device_secret') ?: $request->header('X-Job-Alert-Device-Secret')))
        );
    }

    private function unauthorizedResponse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'This device could not be authorized.',
            'errors' => [
                'device' => ['Unauthorized device management request.'],
            ],
        ], 403);
    }
}
