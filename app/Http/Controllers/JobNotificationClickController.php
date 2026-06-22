<?php

namespace App\Http\Controllers;

use App\Models\JobNotificationDelivery;
use App\Services\Jobs\JobNotificationClickTrackingService;
use App\Services\Jobs\JobNotificationTargetUrlService;
use Illuminate\Http\RedirectResponse;

class JobNotificationClickController extends Controller
{
    public function __construct(
        private readonly JobNotificationClickTrackingService $clickTrackingService,
        private readonly JobNotificationTargetUrlService $targetUrlService,
    ) {
    }

    public function __invoke(string $deliveryPublicId): RedirectResponse
    {
        $delivery = JobNotificationDelivery::query()
            ->with(['campaign', 'device'])
            ->where('public_id', $deliveryPublicId)
            ->first();

        if (! $delivery || ! $delivery->campaign) {
            return redirect()->route('jobs.index');
        }

        $targetUrl = $this->targetUrlService->safeTargetOrFallback($delivery->campaign->target_url);

        if (! config('jobs_alerts.click_tracking_enabled', true)) {
            return redirect()->to($targetUrl);
        }

        $this->clickTrackingService->record(
            $delivery,
            request()->userAgent(),
            request()->ip()
        );

        return redirect()->to($targetUrl);
    }
}
