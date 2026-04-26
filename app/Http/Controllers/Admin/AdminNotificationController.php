<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\AdminNotificationService;
use App\Support\PlanType;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AdminNotificationController extends Controller
{
    public function index(AdminNotificationService $notificationService): View
    {
        return view('admin.notifications.index', [
            'students' => User::query()->where('role', 'student')->orderBy('name')->get(['id', 'name', 'email', 'plan_type', 'status']),
            'planTypes' => PlanType::all(),
            'campaigns' => $notificationService->recentCampaigns(),
        ]);
    }

    public function store(Request $request, AdminNotificationService $notificationService): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'body' => ['required', 'string', 'max:10000'],
            'type' => ['required', 'in:info,success,warning,error'],
            'action_url' => ['nullable', 'string', 'max:255'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['required', 'in:onesignal,whatsapp,mail,in_app'],
            'recipient_user_ids' => ['nullable', 'array'],
            'recipient_user_ids.*' => ['nullable', 'exists:users,id'],
            'audience_plan_types' => ['nullable', 'array'],
            'audience_plan_types.*' => ['nullable', 'in:trial,free,premium'],
            'audience_statuses' => ['nullable', 'array'],
            'audience_statuses.*' => ['nullable', 'in:active,inactive'],
        ]);

        if (empty($data['recipient_user_ids']) && empty($data['audience_plan_types']) && empty($data['audience_statuses'])) {
            return back()->withErrors([
                'title' => 'Choose at least one student audience or selected student before sending notifications.',
            ])->withInput();
        }

        $campaign = $notificationService->send($request->user(), $data);

        $sentCount = $campaign->deliveries->where('status', 'sent')->count();
        $failedCount = $campaign->deliveries->where('status', 'failed')->count();
        $skippedCount = $campaign->deliveries->where('status', 'skipped')->count();

        return back()->with('status', "Notification campaign sent. Delivered {$sentCount}, failed {$failedCount}, skipped {$skippedCount}.");
    }
}
