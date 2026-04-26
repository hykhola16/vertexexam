<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemAlert;
use App\Services\Monitoring\SystemAlertService;
use App\Services\Monitoring\SystemHealthService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SystemHealthController extends Controller
{
    public function index(Request $request, SystemHealthService $healthService, SystemAlertService $alertService): View
    {
        $filter = (string) $request->query('filter', 'all');
        $latestSnapshot = $healthService->latestSnapshot();

        return view('admin.system-health.index', [
            'latestSnapshot' => $latestSnapshot,
            'recentAlerts' => $alertService->recentAlerts($filter === 'all' ? null : $filter, 40),
            'filter' => $filter,
            'settings' => $alertService->currentSettings(),
        ]);
    }

    public function refresh(SystemHealthService $healthService): RedirectResponse
    {
        $healthService->runCheck();

        return back()->with('status', 'System health check completed.');
    }

    public function resolve(SystemAlert $alert, SystemAlertService $alertService): RedirectResponse
    {
        $alertService->markResolved($alert);

        return back()->with('status', 'Alert marked as resolved.');
    }

    public function sendTestEmail(SystemAlertService $alertService): RedirectResponse
    {
        $alertService->sendTestAlert();

        return back()->with('status', 'System alert test email sent.');
    }
}
