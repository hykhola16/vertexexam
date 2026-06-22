<?php

namespace App\Http\Requests\Jobs;

use App\Support\Jobs\JobAlertOptions;
use Illuminate\Foundation\Http\FormRequest;

class SubscribeWebPushRequest extends FormRequest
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
            'permission_status' => ['required', 'string'],
            'subscription' => ['required', 'array'],
            'subscription.endpoint' => ['required', 'string', 'max:4000'],
            'subscription.keys' => ['required', 'array'],
            'subscription.keys.p256dh' => ['required', 'string', 'max:1000'],
            'subscription.keys.auth' => ['required', 'string', 'max:1000'],
            'browser_name' => ['nullable', 'string', 'max:120'],
            'browser_version' => ['nullable', 'string', 'max:60'],
            'os_name' => ['nullable', 'string', 'max:120'],
            'os_version' => ['nullable', 'string', 'max:60'],
            'locale' => ['nullable', 'string', 'max:20'],
            'timezone' => ['nullable', 'string', 'max:80'],
            'metadata' => ['nullable', 'array'],
        ];
    }

    public function registrationPayload(): array
    {
        return [
            'public_id' => $this->input('public_id'),
            'device_secret' => $this->input('device_secret'),
            'installation_uuid' => $this->string('installation_uuid')->toString(),
            'channel' => JobAlertOptions::CHANNEL_WEB_PUSH,
            'platform' => JobAlertOptions::PLATFORM_WEB,
            'permission_status' => $this->input('permission_status'),
            'push_endpoint' => data_get($this->validated(), 'subscription.endpoint'),
            'push_p256dh' => data_get($this->validated(), 'subscription.keys.p256dh'),
            'push_auth' => data_get($this->validated(), 'subscription.keys.auth'),
            'browser_name' => $this->input('browser_name'),
            'browser_version' => $this->input('browser_version'),
            'os_name' => $this->input('os_name'),
            'os_version' => $this->input('os_version'),
            'locale' => $this->input('locale'),
            'timezone' => $this->input('timezone'),
            'metadata' => $this->input('metadata', []),
        ];
    }
}
