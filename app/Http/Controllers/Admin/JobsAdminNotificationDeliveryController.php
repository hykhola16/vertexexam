<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Jobs\RetryJobNotificationDeliveryRequest;
use App\Models\JobNotificationDelivery;
use App\Services\Jobs\JobNotificationCampaignService;
use Illuminate\Http\RedirectResponse;

class JobsAdminNotificationDeliveryController extends Controller
{
    public function __construct(
        private readonly JobNotificationCampaignService $campaignService,
    ) {
    }

    public function retry(RetryJobNotificationDeliveryRequest $request, JobNotificationDelivery $delivery): RedirectResponse
    {
        $this->campaignService->retryDelivery($delivery);

        return back()->with('status', 'Delivery retry queued.');
    }
}
