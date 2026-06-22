<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Jobs\JobsNotificationExportRequest;
use App\Services\Jobs\JobNotificationExportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JobsAdminNotificationExportController extends Controller
{
    public function __construct(
        private readonly JobNotificationExportService $exportService,
    ) {
    }

    public function __invoke(JobsNotificationExportRequest $request): StreamedResponse
    {
        return $this->exportService->stream($request->string('type')->toString(), $request->validated());
    }
}
