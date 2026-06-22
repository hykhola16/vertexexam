<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Jobs\JobsNotificationAnalyticsFilterRequest;
use App\Http\Requests\Jobs\RebuildJobNotificationMetricsRequest;
use App\Models\JobNotificationCampaign;
use App\Models\JobNotificationDelivery;
use App\Models\JobNotificationDevice;
use App\Models\JobNotificationOperationalAlert;
use App\Models\JobNotificationProviderMetric;
use App\Services\Jobs\JobNotificationAnalyticsService;
use App\Services\Jobs\JobNotificationCampaignMetricsService;
use App\Services\Jobs\JobNotificationDeviceHealthService;
use App\Services\Jobs\JobNotificationOperationalAlertService;
use App\Services\Jobs\JobNotificationProviderMetricsService;
use App\Support\Jobs\JobsAdminSidebar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class JobsAdminNotificationAnalyticsController extends Controller
{
    public function __construct(
        private readonly JobNotificationAnalyticsService $analyticsService,
        private readonly JobNotificationProviderMetricsService $providerMetricsService,
        private readonly JobNotificationCampaignMetricsService $campaignMetricsService,
        private readonly JobNotificationDeviceHealthService $deviceHealthService,
        private readonly JobNotificationOperationalAlertService $operationalAlertService,
    ) {
    }

    public function overview(JobsNotificationAnalyticsFilterRequest $request): View
    {
        $range = $this->resolveRange($request);
        $overview = $this->analyticsService->overview($range['from'], $range['to']);

        return view('jobs.admin.notifications.analytics.overview', [
            'sidebarItems' => JobsAdminSidebar::items(),
            'range' => $range,
            'overview' => $overview,
            'providerHealth' => $this->providerMetricsService->healthSummary(),
            'openAlerts' => JobNotificationOperationalAlert::query()->whereIn('status', ['open', 'acknowledged'])->latest('triggered_at')->limit(8)->get(),
            'recentCampaigns' => JobNotificationCampaign::query()->with(['metric', 'recruitment'])->latest()->limit(10)->get(),
        ]);
    }

    public function campaigns(JobsNotificationAnalyticsFilterRequest $request): View
    {
        $range = $this->resolveRange($request);
        $campaigns = JobNotificationCampaign::query()
            ->with(['metric', 'recruitment', 'event'])
            ->when($request->filled('channel'), fn ($query) => $query->where('channel', $request->string('channel')->toString()))
            ->when($request->filled('provider'), fn ($query) => $query->where('provider', $request->string('provider')->toString()))
            ->whereBetween('created_at', [$range['from'], $range['to']])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('jobs.admin.notifications.analytics.campaigns', [
            'sidebarItems' => JobsAdminSidebar::items(),
            'range' => $range,
            'campaigns' => $campaigns,
        ]);
    }

    public function deliveries(JobsNotificationAnalyticsFilterRequest $request): View
    {
        $range = $this->resolveRange($request);
        $deliveries = JobNotificationDelivery::query()
            ->with(['campaign', 'device', 'attempts'])
            ->when($request->filled('campaign'), function ($query) use ($request): void {
                $query->whereHas('campaign', fn ($campaign) => $campaign->where('public_id', $request->string('campaign')->toString()));
            })
            ->when($request->filled('channel'), fn ($query) => $query->where('channel', $request->string('channel')->toString()))
            ->when($request->filled('provider'), fn ($query) => $query->where('provider', $request->string('provider')->toString()))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')->toString()))
            ->when($request->filled('failure_category'), fn ($query) => $query->where('failure_category', $request->string('failure_category')->toString()))
            ->whereBetween('created_at', [$range['from'], $range['to']])
            ->latest('last_attempt_at')
            ->paginate(20)
            ->withQueryString();

        return view('jobs.admin.notifications.analytics.deliveries', [
            'sidebarItems' => JobsAdminSidebar::items(),
            'range' => $range,
            'deliveries' => $deliveries,
        ]);
    }

    public function retries(JobsNotificationAnalyticsFilterRequest $request): View
    {
        $range = $this->resolveRange($request);
        $deliveries = JobNotificationDelivery::query()
            ->with(['campaign', 'device', 'attempts'])
            ->where('status', 'failed')
            ->whereBetween('created_at', [$range['from'], $range['to']])
            ->latest('next_retry_at')
            ->paginate(20)
            ->withQueryString();

        return view('jobs.admin.notifications.analytics.retries', [
            'sidebarItems' => JobsAdminSidebar::items(),
            'range' => $range,
            'deliveries' => $deliveries,
            'dueNowCount' => JobNotificationDelivery::query()->pendingRetry()->count(),
            'scheduledLaterCount' => JobNotificationDelivery::query()->where('status', 'failed')->where('is_retryable', true)->where('next_retry_at', '>', now())->count(),
            'retryExhaustedCount' => JobNotificationDelivery::query()->whereNotNull('retry_exhausted_at')->count(),
        ]);
    }

    public function devices(JobsNotificationAnalyticsFilterRequest $request): View
    {
        $devices = JobNotificationDevice::query()
            ->when($request->filled('channel'), fn ($query) => $query->where('channel', $request->string('channel')->toString()))
            ->when($request->filled('provider'), fn ($query) => $query->where('provider', $request->string('provider')->toString()))
            ->when($request->filled('platform'), fn ($query) => $query->where('platform', $request->string('platform')->toString()))
            ->latest('last_seen_at')
            ->paginate(20)
            ->through(function (JobNotificationDevice $device) {
                $device->health_summary = $this->deviceHealthService->summarize($device);

                return $device;
            })
            ->withQueryString();

        return view('jobs.admin.notifications.analytics.devices', [
            'sidebarItems' => JobsAdminSidebar::items(),
            'devices' => $devices,
            'staleSummary' => $this->deviceHealthService->staleSummary(),
        ]);
    }

    public function preferences(JobsNotificationAnalyticsFilterRequest $request): View
    {
        return view('jobs.admin.notifications.analytics.preferences', [
            'sidebarItems' => JobsAdminSidebar::items(),
            'insights' => $this->analyticsService->preferenceInsights(),
        ]);
    }

    public function events(JobsNotificationAnalyticsFilterRequest $request): View
    {
        $range = $this->resolveRange($request);

        return view('jobs.admin.notifications.analytics.events', [
            'sidebarItems' => JobsAdminSidebar::items(),
            'range' => $range,
            'rows' => $this->analyticsService->eventPerformance($range['from'], $range['to']),
        ]);
    }

    public function providers(JobsNotificationAnalyticsFilterRequest $request): View
    {
        return view('jobs.admin.notifications.analytics.providers', [
            'sidebarItems' => JobsAdminSidebar::items(),
            'summaries' => $this->providerMetricsService->healthSummary(),
            'recentMetrics' => JobNotificationProviderMetric::query()->latest('metric_hour')->paginate(20)->withQueryString(),
        ]);
    }

    public function alerts(JobsNotificationAnalyticsFilterRequest $request): View
    {
        $alerts = JobNotificationOperationalAlert::query()
            ->latest('triggered_at')
            ->paginate(20)
            ->withQueryString();

        return view('jobs.admin.notifications.analytics.alerts', [
            'sidebarItems' => JobsAdminSidebar::items(),
            'alerts' => $alerts,
        ]);
    }

    public function rebuild(RebuildJobNotificationMetricsRequest $request): RedirectResponse
    {
        $date = $request->filled('date') ? Carbon::parse($request->string('date')->toString()) : now();
        $this->analyticsService->aggregateDate($date);
        $this->campaignMetricsService->reconcileAllActiveCampaigns();
        $this->providerMetricsService->aggregateHour(now());
        $this->operationalAlertService->evaluate();

        return back()->with('status', 'Jobs notification analytics rebuilt successfully.');
    }

    private function resolveRange(JobsNotificationAnalyticsFilterRequest $request): array
    {
        $from = $request->filled('from') ? Carbon::parse($request->string('from')->toString())->startOfDay() : now()->subDays(29)->startOfDay();
        $to = $request->filled('to') ? Carbon::parse($request->string('to')->toString())->endOfDay() : now()->endOfDay();

        return compact('from', 'to');
    }
}
