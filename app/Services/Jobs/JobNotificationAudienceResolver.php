<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationCampaign;
use App\Models\JobNotificationDevice;
use App\Models\JobNotificationPreference;
use App\Models\JobRecruitment;
use App\Support\Jobs\JobAlertOptions;
use Illuminate\Database\Eloquent\Builder;

class JobNotificationAudienceResolver
{
    public function resolveQuery(JobNotificationCampaign $campaign): Builder
    {
        $campaign->loadMissing('event', 'recruitment');
        $recruitment = $campaign->recruitment ?: $campaign->event?->recruitment;
        $eventType = (string) ($campaign->event?->event_type ?: data_get($campaign->metadata, 'event_type', ''));

        $query = JobNotificationDevice::query()
            ->active()
            ->notPaused()
            ->granted()
            ->when($campaign->is_test_devices_only, fn (Builder $builder) => $builder->where('is_test_device', true))
            ->when($campaign->channel === JobAlertOptions::CHANNEL_WEB_PUSH, fn (Builder $builder) => $builder->webPush()->whereNotNull('push_endpoint'))
            ->when($campaign->channel === JobAlertOptions::CHANNEL_MOBILE_PUSH, fn (Builder $builder) => $builder->mobilePush()->whereNotNull('push_token'))
            ->where(function (Builder $builder) use ($recruitment): void {
                $builder
                    ->whereExists($this->preferenceExistsSubQuery(JobAlertOptions::PREFERENCE_ALL_JOBS))
                    ->orWhereExists($this->preferenceExistsSubQuery(JobAlertOptions::PREFERENCE_RECRUITMENT, 'recruitment_id', $recruitment?->id))
                    ->orWhereExists($this->preferenceExistsSubQuery(JobAlertOptions::PREFERENCE_EXAM, 'exam_name', $recruitment?->exam_name))
                    ->orWhereExists($this->preferenceExistsSubQuery(JobAlertOptions::PREFERENCE_ORGANIZATION, 'organization_name', $recruitment?->organization_name))
                    ->orWhereExists($this->preferenceExistsSubQuery(JobAlertOptions::PREFERENCE_DEPARTMENT, 'department_name', $recruitment?->department_name))
                    ->orWhereExists($this->preferenceExistsSubQuery(JobAlertOptions::PREFERENCE_STATE, 'state_name', $recruitment?->state_name))
                    ->orWhereExists($this->preferenceExistsSubQuery(JobAlertOptions::PREFERENCE_DISTRICT, 'district_name', $recruitment?->district_name))
                    ->orWhereExists($this->preferenceExistsSubQuery(JobAlertOptions::PREFERENCE_CATEGORY, 'category_name', $recruitment?->category_name));
            });

        if ($eventType !== '') {
            $query->where(function (Builder $builder) use ($eventType): void {
                $builder
                    ->whereNotExists($this->eventTypePreferenceBaseSubQuery())
                    ->orWhereExists($this->preferenceExistsSubQuery(JobAlertOptions::PREFERENCE_EVENT_TYPE, 'event_type', $eventType));
            });
        }

        return $query->distinct('job_notification_devices.id');
    }

    public function counts(JobNotificationCampaign $campaign): array
    {
        $base = $this->resolveQuery($campaign);

        return [
            'matched' => (clone $base)->count('job_notification_devices.id'),
            'web' => (clone $base)->where('channel', JobAlertOptions::CHANNEL_WEB_PUSH)->count('job_notification_devices.id'),
            'mobile' => (clone $base)->where('channel', JobAlertOptions::CHANNEL_MOBILE_PUSH)->count('job_notification_devices.id'),
            'denied' => JobNotificationDevice::query()->where('permission_status', JobAlertOptions::PERMISSION_DENIED)->count(),
            'paused' => JobNotificationDevice::query()->where('is_paused', true)->count(),
            'inactive' => JobNotificationDevice::query()->where('is_active', false)->count(),
        ];
    }

    public function matchSummary(?JobRecruitment $recruitment): array
    {
        return [
            'recruitment_id' => $recruitment?->id,
            'organization_name' => $recruitment?->organization_name,
            'department_name' => $recruitment?->department_name,
            'exam_name' => $recruitment?->exam_name,
            'state_name' => $recruitment?->state_name,
            'district_name' => $recruitment?->district_name,
            'category_name' => $recruitment?->category_name,
        ];
    }

    private function preferenceExistsSubQuery(string $type, ?string $field = null, mixed $value = null): \Closure
    {
        return function ($query) use ($type, $field, $value): void {
            $query->selectRaw('1')
                ->from((new JobNotificationPreference())->getTable().' as jnp')
                ->whereColumn('jnp.device_id', 'job_notification_devices.id')
                ->where('jnp.preference_type', $type)
                ->where('jnp.is_enabled', true);

            if ($field !== null && $value !== null && $value !== '') {
                $query->where('jnp.'.$field, $value);
            }
        };
    }

    private function eventTypePreferenceBaseSubQuery(): \Closure
    {
        return function ($query): void {
            $query->selectRaw('1')
                ->from((new JobNotificationPreference())->getTable().' as jnp')
                ->whereColumn('jnp.device_id', 'job_notification_devices.id')
                ->where('jnp.preference_type', JobAlertOptions::PREFERENCE_EVENT_TYPE)
                ->where('jnp.is_enabled', true);
        };
    }
}
