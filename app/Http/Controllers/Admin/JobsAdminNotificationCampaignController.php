<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Jobs\CreateJobNotificationCampaignRequest;
use App\Http\Requests\Jobs\ScheduleJobNotificationCampaignRequest;
use App\Http\Requests\Jobs\SendJobNotificationCampaignRequest;
use App\Models\JobNotificationCampaign;
use App\Models\JobNotificationEvent;
use App\Models\JobRecruitment;
use App\Services\Jobs\JobNotificationCampaignService;
use App\Services\Jobs\JobNotificationEventService;
use App\Support\Jobs\JobAlertOptions;
use App\Support\Jobs\JobsAdminSidebar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class JobsAdminNotificationCampaignController extends Controller
{
    public function __construct(
        private readonly JobNotificationCampaignService $campaignService,
        private readonly JobNotificationEventService $eventService,
    ) {
    }

    public function index(Request $request): View
    {
        $campaigns = JobNotificationCampaign::query()
            ->with(['event.recruitment', 'recruitment', 'creator'])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        $events = JobNotificationEvent::query()
            ->with('recruitment')
            ->latest('occurred_at')
            ->limit(8)
            ->get();

        return view('jobs.admin.notifications.index', [
            'sidebarItems' => $this->sidebarItems(),
            'campaigns' => $campaigns,
            'recentEvents' => $events,
            'audienceTypes' => JobAlertOptions::audienceTypes(),
            'channelOptions' => JobAlertOptions::campaignChannels(),
            'statusOptions' => JobAlertOptions::campaignStatuses(),
        ]);
    }

    public function create(Request $request): View
    {
        $event = null;
        $prefill = [
            'title' => '',
            'body' => '',
            'target_url' => route('jobs.index'),
            'audience_type' => JobAlertOptions::AUDIENCE_CUSTOM_COMBINATION,
            'channel' => JobAlertOptions::CHANNEL_BOTH,
            'status' => JobAlertOptions::CAMPAIGN_DRAFT,
            'recruitment_id' => null,
            'notification_event_id' => null,
            'is_test_devices_only' => false,
        ];

        if ($request->filled('event')) {
            $event = JobNotificationEvent::query()->with('recruitment')->findOrFail($request->integer('event'));
            $prefill = array_merge($prefill, $this->eventService->suggestedCampaignPayload($event));
        }

        return view('jobs.admin.notifications.create', [
            'sidebarItems' => $this->sidebarItems(),
            'event' => $event,
            'prefill' => $prefill,
            'audienceTypes' => JobAlertOptions::audienceTypes(),
            'channelOptions' => JobAlertOptions::campaignChannels(),
            'events' => JobNotificationEvent::query()->with('recruitment')->latest('occurred_at')->limit(50)->get(),
            'recruitments' => JobRecruitment::query()
                ->where('is_public', true)
                ->latest('latest_public_update_at')
                ->limit(80)
                ->get(['id', 'title', 'organization_name', 'slug']),
        ]);
    }

    public function store(CreateJobNotificationCampaignRequest $request): RedirectResponse
    {
        $campaign = $this->campaignService->createDraft($request->user(), $request->validated());

        return redirect()
            ->route('jobs.admin.notifications.show', $campaign)
            ->with('status', 'Jobs alert campaign draft saved.');
    }

    public function show(JobNotificationCampaign $campaign): View
    {
        $campaign->load([
            'event.recruitment',
            'recruitment',
            'creator',
            'approver',
            'deliveries.device',
        ]);

        return view('jobs.admin.notifications.show', [
            'sidebarItems' => $this->sidebarItems(),
            'campaign' => $campaign,
            'preview' => $this->campaignService->preview($campaign),
        ]);
    }

    public function sendNow(SendJobNotificationCampaignRequest $request, JobNotificationCampaign $campaign): RedirectResponse
    {
        $this->campaignService->sendNow($campaign, $request->user());

        return back()->with('status', 'Jobs alert campaign queued for delivery.');
    }

    public function schedule(ScheduleJobNotificationCampaignRequest $request, JobNotificationCampaign $campaign): RedirectResponse
    {
        $this->campaignService->schedule($campaign, $request->user(), $request->string('scheduled_at')->toString());

        return back()->with('status', 'Jobs alert campaign scheduled successfully.');
    }

    public function cancel(Request $request, JobNotificationCampaign $campaign): RedirectResponse
    {
        $this->campaignService->cancel($campaign);

        return back()->with('status', 'Jobs alert campaign cancelled.');
    }

    public function duplicate(Request $request, JobNotificationCampaign $campaign): RedirectResponse
    {
        $copy = $this->campaignService->duplicate($campaign, $request->user());

        return redirect()
            ->route('jobs.admin.notifications.show', $copy)
            ->with('status', 'Jobs alert campaign duplicated.');
    }

    private function sidebarItems(): array
    {
        return JobsAdminSidebar::items();
    }
}
