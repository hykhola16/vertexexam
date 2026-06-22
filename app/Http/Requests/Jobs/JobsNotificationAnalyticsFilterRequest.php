<?php

namespace App\Http\Requests\Jobs;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class JobsNotificationAnalyticsFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'channel' => ['nullable', 'string', Rule::in(['web_push', 'mobile_push'])],
            'provider' => ['nullable', 'string', Rule::in(['web_push', 'onesignal'])],
            'status' => ['nullable', 'string', 'max:80'],
            'failure_category' => ['nullable', 'string', 'max:80'],
            'campaign' => ['nullable', 'string', 'max:40'],
            'platform' => ['nullable', 'string', 'max:40'],
            'sort' => ['nullable', 'string', 'max:40'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
