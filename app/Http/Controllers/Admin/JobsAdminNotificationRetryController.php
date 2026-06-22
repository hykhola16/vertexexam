<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Jobs\BulkRetryJobNotificationDeliveriesRequest;
use App\Http\Requests\Jobs\RetryJobNotificationDeliveryRequest;
use App\Models\JobNotificationDelivery;
use App\Services\Jobs\JobNotificationRetryService;
use Illuminate\Http\RedirectResponse;

class JobsAdminNotificationRetryController extends Controller
{
    public function __construct(
        private readonly JobNotificationRetryService $retryService,
    ) {
    }

    public function process(BulkRetryJobNotificationDeliveriesRequest $request): RedirectResponse
    {
        $processed = $this->retryService->processDue((int) $request->input('chunk', 200));

        return back()->with('status', "Processed {$processed} due retries.");
    }

    public function retry(RetryJobNotificationDeliveryRequest $request, JobNotificationDelivery $delivery): RedirectResponse
    {
        $this->retryService->retry($delivery);

        return back()->with('status', 'Delivery retry queued.');
    }

    public function cancel(RetryJobNotificationDeliveryRequest $request, JobNotificationDelivery $delivery): RedirectResponse
    {
        $this->retryService->cancel($delivery);

        return back()->with('status', 'Retry cancelled for this delivery.');
    }
}
