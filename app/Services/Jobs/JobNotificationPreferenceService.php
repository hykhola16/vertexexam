<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationDevice;
use App\Models\JobNotificationPreference;
use App\Support\Jobs\JobAlertOptions;
use Illuminate\Support\Facades\DB;

class JobNotificationPreferenceService
{
    public function sync(JobNotificationDevice $device, array $payload): array
    {
        return DB::transaction(function () use ($device, $payload): array {
            $device->preferences()->delete();

            $rows = [];

            if ((bool) ($payload['all_jobs'] ?? false)) {
                $rows[] = $this->makeRow(JobAlertOptions::PREFERENCE_ALL_JOBS);
            }

            foreach ((array) ($payload['recruitment_ids'] ?? []) as $recruitmentId) {
                $rows[] = $this->makeRow(JobAlertOptions::PREFERENCE_RECRUITMENT, [
                    'recruitment_id' => (int) $recruitmentId,
                ]);
            }

            foreach ((array) ($payload['organizations'] ?? []) as $organization) {
                $rows[] = $this->makeRow(JobAlertOptions::PREFERENCE_ORGANIZATION, [
                    'organization_name' => trim((string) $organization),
                ]);
            }

            foreach ((array) ($payload['departments'] ?? []) as $department) {
                $rows[] = $this->makeRow(JobAlertOptions::PREFERENCE_DEPARTMENT, [
                    'department_name' => trim((string) $department),
                ]);
            }

            foreach ((array) ($payload['states'] ?? []) as $state) {
                $rows[] = $this->makeRow(JobAlertOptions::PREFERENCE_STATE, [
                    'state_name' => trim((string) $state),
                ]);
            }

            foreach ((array) ($payload['districts'] ?? []) as $district) {
                $rows[] = $this->makeRow(JobAlertOptions::PREFERENCE_DISTRICT, [
                    'district_name' => trim((string) $district),
                ]);
            }

            foreach ((array) ($payload['categories'] ?? []) as $category) {
                $rows[] = $this->makeRow(JobAlertOptions::PREFERENCE_CATEGORY, [
                    'category_name' => trim((string) $category),
                ]);
            }

            foreach ((array) ($payload['exams'] ?? []) as $exam) {
                $rows[] = $this->makeRow(JobAlertOptions::PREFERENCE_EXAM, [
                    'exam_name' => trim((string) $exam),
                ]);
            }

            foreach ((array) ($payload['event_types'] ?? []) as $eventType) {
                $rows[] = $this->makeRow(JobAlertOptions::PREFERENCE_EVENT_TYPE, [
                    'event_type' => trim((string) $eventType),
                ]);
            }

            collect($rows)
                ->filter(fn (array $row) => $row['dedupe_key'] !== '')
                ->unique('dedupe_key')
                ->values()
                ->each(fn (array $row) => $device->preferences()->create($row));

            return $this->summarize($device->fresh('preferences'));
        });
    }

    public function summarize(JobNotificationDevice $device): array
    {
        $preferences = $device->preferences;

        return [
            'all_jobs' => $preferences->contains(fn (JobNotificationPreference $row) => $row->preference_type === JobAlertOptions::PREFERENCE_ALL_JOBS),
            'recruitment_ids' => $preferences->where('preference_type', JobAlertOptions::PREFERENCE_RECRUITMENT)->pluck('recruitment_id')->filter()->values()->all(),
            'organizations' => $preferences->where('preference_type', JobAlertOptions::PREFERENCE_ORGANIZATION)->pluck('organization_name')->filter()->values()->all(),
            'departments' => $preferences->where('preference_type', JobAlertOptions::PREFERENCE_DEPARTMENT)->pluck('department_name')->filter()->values()->all(),
            'states' => $preferences->where('preference_type', JobAlertOptions::PREFERENCE_STATE)->pluck('state_name')->filter()->values()->all(),
            'districts' => $preferences->where('preference_type', JobAlertOptions::PREFERENCE_DISTRICT)->pluck('district_name')->filter()->values()->all(),
            'categories' => $preferences->where('preference_type', JobAlertOptions::PREFERENCE_CATEGORY)->pluck('category_name')->filter()->values()->all(),
            'exams' => $preferences->where('preference_type', JobAlertOptions::PREFERENCE_EXAM)->pluck('exam_name')->filter()->values()->all(),
            'event_types' => $preferences->where('preference_type', JobAlertOptions::PREFERENCE_EVENT_TYPE)->pluck('event_type')->filter()->values()->all(),
        ];
    }

    private function makeRow(string $type, array $attributes = []): array
    {
        $normalized = [
            'preference_type' => $type,
            'recruitment_id' => $attributes['recruitment_id'] ?? null,
            'organization_name' => $attributes['organization_name'] ?? null,
            'department_name' => $attributes['department_name'] ?? null,
            'state_name' => $attributes['state_name'] ?? null,
            'district_name' => $attributes['district_name'] ?? null,
            'category_name' => $attributes['category_name'] ?? null,
            'exam_name' => $attributes['exam_name'] ?? null,
            'event_type' => $attributes['event_type'] ?? null,
            'is_enabled' => true,
        ];

        $normalized['dedupe_key'] = hash('sha256', implode('|', [
            $normalized['preference_type'],
            $normalized['recruitment_id'] ?? '',
            mb_strtolower(trim((string) ($normalized['organization_name'] ?? '')), 'UTF-8'),
            mb_strtolower(trim((string) ($normalized['department_name'] ?? '')), 'UTF-8'),
            mb_strtolower(trim((string) ($normalized['state_name'] ?? '')), 'UTF-8'),
            mb_strtolower(trim((string) ($normalized['district_name'] ?? '')), 'UTF-8'),
            mb_strtolower(trim((string) ($normalized['category_name'] ?? '')), 'UTF-8'),
            mb_strtolower(trim((string) ($normalized['exam_name'] ?? '')), 'UTF-8'),
            mb_strtolower(trim((string) ($normalized['event_type'] ?? '')), 'UTF-8'),
        ]));

        return $normalized;
    }
}
