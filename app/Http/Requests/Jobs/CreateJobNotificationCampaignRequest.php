<?php

namespace App\Http\Requests\Jobs;

use App\Support\Jobs\JobAlertOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateJobNotificationCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'notification_event_id' => ['nullable', 'integer', 'exists:job_notification_events,id'],
            'recruitment_id' => ['nullable', 'integer', 'exists:job_recruitments,id'],
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:220'],
            'target_url' => ['required', 'url', 'max:2000'],
            'image_url' => ['nullable', 'url', 'max:2000'],
            'audience_type' => ['required', 'string', Rule::in(JobAlertOptions::audienceTypes())],
            'channel' => ['required', 'string', Rule::in(JobAlertOptions::campaignChannels())],
            'status' => ['nullable', 'string', Rule::in(JobAlertOptions::campaignStatuses())],
            'scheduled_at' => ['nullable', 'date'],
            'is_test_devices_only' => ['nullable', 'boolean'],
        ];
    }
}
