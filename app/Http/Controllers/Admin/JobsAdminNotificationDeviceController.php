<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Jobs\DisableJobNotificationDeviceRequest;
use App\Http\Requests\Jobs\ReactivateJobNotificationDeviceRequest;
use App\Models\JobNotificationDevice;
use Illuminate\Http\RedirectResponse;

class JobsAdminNotificationDeviceController extends Controller
{
    public function disable(DisableJobNotificationDeviceRequest $request, JobNotificationDevice $device): RedirectResponse
    {
        $device->forceFill([
            'is_active' => false,
            'disabled_at' => now(),
            'disable_reason' => $request->input('reason', 'disabled_by_admin'),
        ])->save();

        return back()->with('status', 'Notification device disabled.');
    }

    public function reactivate(ReactivateJobNotificationDeviceRequest $request, JobNotificationDevice $device): RedirectResponse
    {
        $device->forceFill([
            'is_active' => true,
            'is_paused' => false,
            'disabled_at' => null,
            'disable_reason' => null,
        ])->save();

        return back()->with('status', 'Notification device reactivated.');
    }
}
