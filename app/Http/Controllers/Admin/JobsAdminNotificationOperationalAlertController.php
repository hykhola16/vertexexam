<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Jobs\AcknowledgeJobNotificationOperationalAlertRequest;
use App\Http\Requests\Jobs\ResolveJobNotificationOperationalAlertRequest;
use App\Models\JobNotificationOperationalAlert;
use App\Services\Jobs\JobNotificationOperationalAlertService;
use Illuminate\Http\RedirectResponse;

class JobsAdminNotificationOperationalAlertController extends Controller
{
    public function __construct(
        private readonly JobNotificationOperationalAlertService $alertService,
    ) {
    }

    public function acknowledge(AcknowledgeJobNotificationOperationalAlertRequest $request, JobNotificationOperationalAlert $alert): RedirectResponse
    {
        $this->alertService->acknowledge($alert, $request->user());

        return back()->with('status', 'Operational alert acknowledged.');
    }

    public function resolve(ResolveJobNotificationOperationalAlertRequest $request, JobNotificationOperationalAlert $alert): RedirectResponse
    {
        $this->alertService->resolve($alert);

        return back()->with('status', 'Operational alert resolved.');
    }
}
