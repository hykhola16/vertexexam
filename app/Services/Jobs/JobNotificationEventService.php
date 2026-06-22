<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationEvent;
use App\Models\JobRecruitment;
use App\Models\User;
use App\Support\Jobs\JobAlertOptions;
use App\Support\Jobs\RecruitmentLifecycleOptions;
use Illuminate\Support\Str;

class JobNotificationEventService
{
    public function ensureForLifecycleEntity(
        JobRecruitment $recruitment,
        string $entityType,
        int $entityId,
        string $eventType,
        string $eventAction,
        array $context = [],
        ?User $user = null,
    ): JobNotificationEvent {
        $dedupeKey = hash('sha256', implode('|', [
            $recruitment->id,
            $entityType,
            $entityId,
            $eventType,
            $eventAction,
        ]));

        $event = JobNotificationEvent::query()->firstOrNew([
            'dedupe_key' => $dedupeKey,
        ]);

        if (! $event->exists) {
            $event->public_id = $this->generatePublicId();
        }

        $event->fill([
            'recruitment_id' => $recruitment->id,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'event_type' => $eventType,
            'event_action' => $eventAction,
            'title' => $context['title'] ?? $this->suggestedTitle($recruitment, $eventType),
            'summary' => $context['summary'] ?? $this->suggestedBody($recruitment, $eventType),
            'target_url' => $context['target_url'] ?? route('jobs.show', $recruitment->slug),
            'occurred_at' => $context['occurred_at'] ?? now(),
            'created_by' => $user?->id,
            'metadata' => array_merge([
                'organization' => $recruitment->organization_name,
                'exam_name' => $recruitment->exam_name,
                'state_name' => $recruitment->state_name,
                'category_name' => $recruitment->category_name,
            ], $context['metadata'] ?? []),
        ]);
        $event->save();

        return $event->fresh();
    }

    public function latestForRecruitment(JobRecruitment $recruitment): ?JobNotificationEvent
    {
        return JobNotificationEvent::query()
            ->where('recruitment_id', $recruitment->id)
            ->latest('occurred_at')
            ->latest('id')
            ->first();
    }

    public function suggestedCampaignPayload(JobNotificationEvent $event): array
    {
        $event->loadMissing('recruitment');

        return [
            'notification_event_id' => $event->id,
            'recruitment_id' => $event->recruitment_id,
            'title' => $event->title,
            'body' => $event->summary ?: $this->suggestedBody($event->recruitment, $event->event_type),
            'target_url' => $event->target_url,
            'audience_type' => match ($event->event_type) {
                JobAlertOptions::EVENT_JOB_VACANCY => JobAlertOptions::AUDIENCE_CUSTOM_COMBINATION,
                default => JobAlertOptions::AUDIENCE_RECRUITMENT_FOLLOWERS,
            },
            'channel' => JobAlertOptions::CHANNEL_BOTH,
            'status' => JobAlertOptions::CAMPAIGN_DRAFT,
        ];
    }

    public function suggestedTitle(JobRecruitment $recruitment, string $eventType): string
    {
        $baseName = trim((string) ($recruitment->exam_name ?: $recruitment->organization_name ?: $recruitment->title));

        return match ($eventType) {
            JobAlertOptions::EVENT_ADMIT_CARD => $baseName.' Admit Card Released',
            JobAlertOptions::EVENT_ANSWER_KEY => $baseName.' Answer Key Released',
            JobAlertOptions::EVENT_REVISED_ANSWER_KEY => $baseName.' Revised Answer Key Released',
            JobAlertOptions::EVENT_FINAL_ANSWER_KEY => $baseName.' Final Answer Key Released',
            JobAlertOptions::EVENT_RESULT => $baseName.' Result Declared',
            JobAlertOptions::EVENT_SCORECARD => $baseName.' Scorecard Released',
            JobAlertOptions::EVENT_CUTOFF => $baseName.' Cut-off Released',
            JobAlertOptions::EVENT_MERIT_LIST => $baseName.' Merit List Released',
            JobAlertOptions::EVENT_FINAL_SELECTION => $baseName.' Final Selection Released',
            JobAlertOptions::EVENT_APPLICATION_EXTENDED => $baseName.' Application Deadline Extended',
            JobAlertOptions::EVENT_EXAM_DATE => $baseName.' Exam Date Announced',
            default => $baseName.' '.RecruitmentLifecycleOptions::updateTypeLabel($eventType).' Update',
        };
    }

    public function suggestedBody(JobRecruitment $recruitment, string $eventType): string
    {
        return match ($eventType) {
            JobAlertOptions::EVENT_ADMIT_CARD => 'The admit card is now available. Open the recruitment update to download it and review exam instructions.',
            JobAlertOptions::EVENT_ANSWER_KEY => 'The provisional answer key and objection details are now available for this recruitment.',
            JobAlertOptions::EVENT_REVISED_ANSWER_KEY => 'The revised answer key has been published. Review the updated response details now.',
            JobAlertOptions::EVENT_FINAL_ANSWER_KEY => 'The final answer key has been published for this recruitment.',
            JobAlertOptions::EVENT_RESULT => 'The result has been published. Check your result and next-stage details.',
            JobAlertOptions::EVENT_SCORECARD => 'Your recruitment scorecard details are now available in the latest update.',
            JobAlertOptions::EVENT_CUTOFF => 'The latest cut-off update is now available for this recruitment.',
            JobAlertOptions::EVENT_MERIT_LIST => 'The merit list is now available in the latest recruitment update.',
            JobAlertOptions::EVENT_FINAL_SELECTION => 'The final selection update is now available for this recruitment.',
            JobAlertOptions::EVENT_APPLICATION_EXTENDED => 'The application deadline has been extended. Review the updated dates before you apply.',
            JobAlertOptions::EVENT_EXAM_DATE => 'The exam date is now available. Open the recruitment detail for the schedule and related information.',
            default => Str::limit($recruitment->short_description ?: 'A verified recruitment update is now available.', 170),
        };
    }

    private function generatePublicId(): string
    {
        do {
            $publicId = 'JEV-'.strtoupper(Str::random(10));
        } while (JobNotificationEvent::query()->where('public_id', $publicId)->exists());

        return $publicId;
    }
}
