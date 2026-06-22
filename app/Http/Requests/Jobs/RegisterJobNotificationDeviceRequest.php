<?php

namespace App\Http\Requests\Jobs;

use App\Support\Jobs\JobAlertOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterJobNotificationDeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'public_id' => ['nullable', 'string', 'max:40'],
            'device_secret' => ['nullable', 'string', 'max:255'],
            'installation_uuid' => ['required', 'uuid'],
            'channel' => ['required', 'string', Rule::in(JobAlertOptions::channels())],
            'platform' => ['required', 'string', Rule::in(JobAlertOptions::platforms())],
            'permission_status' => ['nullable', 'string', Rule::in(JobAlertOptions::permissionStatuses())],
            'push_endpoint' => [
                'nullable',
                'string',
                'max:4000',
                Rule::requiredIf(fn (): bool => $this->input('channel') === JobAlertOptions::CHANNEL_WEB_PUSH
                    && $this->input('permission_status', JobAlertOptions::PERMISSION_DEFAULT) === JobAlertOptions::PERMISSION_GRANTED),
            ],
            'push_p256dh' => ['nullable', 'string', 'max:1000'],
            'push_auth' => ['nullable', 'string', 'max:1000'],
            'push_token' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(fn (): bool => $this->input('channel') === JobAlertOptions::CHANNEL_MOBILE_PUSH
                    && $this->input('permission_status', JobAlertOptions::PERMISSION_DEFAULT) === JobAlertOptions::PERMISSION_GRANTED),
            ],
            'device_name' => ['nullable', 'string', 'max:160'],
            'browser_name' => ['nullable', 'string', 'max:120'],
            'browser_version' => ['nullable', 'string', 'max:60'],
            'os_name' => ['nullable', 'string', 'max:120'],
            'os_version' => ['nullable', 'string', 'max:60'],
            'app_version' => ['nullable', 'string', 'max:60'],
            'locale' => ['nullable', 'string', 'max:20'],
            'timezone' => ['nullable', 'string', 'max:80'],
            'is_test_device' => ['nullable', 'boolean'],
            'metadata' => ['nullable', 'array'],
        ];
    }
}
