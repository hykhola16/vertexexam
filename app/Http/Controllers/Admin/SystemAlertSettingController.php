<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\SystemAlertService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SystemAlertSettingController extends Controller
{
    public function edit(SystemAlertService $alertService): View
    {
        return view('admin.system-health.settings', [
            'settings' => $alertService->currentSettings(),
        ]);
    }

    public function update(Request $request, SystemAlertService $alertService): RedirectResponse
    {
        $data = $request->validate([
            'admin_email' => ['required', 'email', 'max:190'],
            'cpu_threshold' => ['required', 'integer', 'min:1', 'max:100'],
            'ram_threshold' => ['required', 'integer', 'min:1', 'max:100'],
            'disk_threshold' => ['required', 'integer', 'min:1', 'max:100'],
            'alert_cooldown_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'enable_email_alerts' => ['nullable', 'boolean'],
            'error_threshold' => ['required', 'integer', 'min:1', 'max:10000'],
            'payment_failure_threshold' => ['required', 'integer', 'min:1', 'max:10000'],
            'ai_failure_threshold' => ['required', 'integer', 'min:1', 'max:10000'],
        ]);

        $data['enable_email_alerts'] = $request->boolean('enable_email_alerts');

        $settings = $alertService->currentSettings();
        $settings->update($data);

        return back()->with('status', 'System alert settings saved.');
    }
}
