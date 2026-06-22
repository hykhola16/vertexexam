<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationDevice;
use App\Support\Jobs\JobAlertOptions;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class JobNotificationDeviceService
{
    public function register(array $payload): array
    {
        return DB::transaction(function () use ($payload): array {
            $device = $this->resolveExistingDevice($payload);
            $plainSecret = null;

            if (! $device) {
                $device = new JobNotificationDevice([
                    'public_id' => $this->generatePublicId(),
                ]);
            }

            if (! $device->exists || $this->shouldRotateSecret($payload, $device)) {
                $plainSecret = $this->generateManagementSecret();
                $device->management_secret_hash = Hash::make($plainSecret);
            }

            $permissionStatus = (string) ($payload['permission_status'] ?? JobAlertOptions::PERMISSION_DEFAULT);
            $endpoint = $this->normalizedEndpoint($payload['push_endpoint'] ?? null);
            // push_token is a generic column name. For mobile_push devices it stores the
            // OneSignal subscription ID; for web_push devices endpoint credentials are used instead.
            $token = $this->normalizedToken($payload['push_token'] ?? null);

            $device->fill([
                'installation_uuid' => $payload['installation_uuid'],
                'channel' => $payload['channel'],
                'provider' => $this->resolveProvider($payload['channel']),
                'platform' => $payload['platform'],
                'push_endpoint' => $endpoint,
                'push_endpoint_hash' => $endpoint ? hash('sha256', $endpoint) : null,
                'push_p256dh' => $payload['push_p256dh'] ?? null,
                'push_auth' => $payload['push_auth'] ?? null,
                'push_token' => $token,
                'push_token_hash' => $token ? hash('sha256', $token) : null,
                'device_name' => $payload['device_name'] ?? null,
                'browser_name' => $payload['browser_name'] ?? null,
                'browser_version' => $payload['browser_version'] ?? null,
                'os_name' => $payload['os_name'] ?? null,
                'os_version' => $payload['os_version'] ?? null,
                'app_version' => $payload['app_version'] ?? null,
                'locale' => $payload['locale'] ?? null,
                'timezone' => $payload['timezone'] ?? null,
                'is_active' => $this->resolveActiveState($permissionStatus, $payload),
                'is_test_device' => (bool) ($payload['is_test_device'] ?? false),
                'permission_status' => $permissionStatus,
                'last_seen_at' => now(),
                'disabled_at' => in_array($permissionStatus, [JobAlertOptions::PERMISSION_DENIED, JobAlertOptions::PERMISSION_REVOKED], true) ? now() : null,
                'disable_reason' => in_array($permissionStatus, [JobAlertOptions::PERMISSION_DENIED, JobAlertOptions::PERMISSION_REVOKED], true) ? 'permission_'.$permissionStatus : null,
                'metadata' => array_filter((array) ($payload['metadata'] ?? []), fn ($value) => $value !== null && $value !== ''),
            ]);
            $device->save();

            return [
                'device' => $device->fresh(),
                'device_secret' => $plainSecret,
            ];
        });
    }

    public function authorize(string $publicId, string $secret): ?JobNotificationDevice
    {
        $device = JobNotificationDevice::query()->where('public_id', $publicId)->first();

        if (! $device || ! Hash::check($secret, $device->management_secret_hash)) {
            return null;
        }

        return $device;
    }

    public function pause(JobNotificationDevice $device): JobNotificationDevice
    {
        $device->forceFill([
            'is_paused' => true,
            'last_seen_at' => now(),
        ])->save();

        return $device->fresh();
    }

    public function resume(JobNotificationDevice $device): JobNotificationDevice
    {
        $device->forceFill([
            'is_paused' => false,
            'last_seen_at' => now(),
        ])->save();

        return $device->fresh();
    }

    public function deactivate(JobNotificationDevice $device, string $reason = 'removed_by_device'): JobNotificationDevice
    {
        $device->forceFill([
            'is_active' => false,
            'disabled_at' => now(),
            'disable_reason' => $reason,
            'permission_status' => JobAlertOptions::PERMISSION_REVOKED,
            'management_secret_hash' => Hash::make($this->generateManagementSecret()),
            'last_seen_at' => now(),
        ])->save();

        return $device->fresh();
    }

    public function markDeliverySuccess(JobNotificationDevice $device): void
    {
        $device->forceFill([
            'failure_count' => 0,
            'last_success_at' => now(),
            'last_seen_at' => now(),
        ])->save();
    }

    public function markDeliveryFailure(JobNotificationDevice $device, ?string $reason = null, bool $disable = false, ?string $permissionStatus = null): void
    {
        $device->forceFill([
            'failure_count' => (int) $device->failure_count + 1,
            'last_failure_at' => now(),
            'last_seen_at' => now(),
            'is_active' => $disable ? false : $device->is_active,
            'disabled_at' => $disable ? now() : $device->disabled_at,
            'disable_reason' => $disable ? $reason : $device->disable_reason,
            'permission_status' => $permissionStatus ?: $device->permission_status,
        ])->save();
    }

    public function serializeForClient(JobNotificationDevice $device, ?string $plainSecret = null): array
    {
        return [
            'public_id' => $device->public_id,
            'device_secret' => $plainSecret,
            'installation_uuid' => $device->installation_uuid,
            'channel' => $device->channel,
            'platform' => $device->platform,
            'permission_status' => $device->permission_status,
            'is_active' => (bool) $device->is_active,
            'is_paused' => (bool) $device->is_paused,
            'is_test_device' => (bool) $device->is_test_device,
            'last_seen_at' => optional($device->last_seen_at)->toIso8601String(),
            'masked_push_token' => $this->maskValue($device->push_token),
            'masked_endpoint' => $this->maskValue($device->push_endpoint),
        ];
    }

    private function resolveExistingDevice(array $payload): ?JobNotificationDevice
    {
        $publicId = trim((string) ($payload['public_id'] ?? ''));
        $deviceSecret = trim((string) ($payload['device_secret'] ?? ''));

        if ($publicId !== '' && $deviceSecret !== '') {
            $authorized = $this->authorize($publicId, $deviceSecret);
            if ($authorized) {
                return $authorized;
            }
        }

        $endpoint = $this->normalizedEndpoint($payload['push_endpoint'] ?? null);
        if ($endpoint) {
            $existingByEndpoint = JobNotificationDevice::query()
                ->where('push_endpoint_hash', hash('sha256', $endpoint))
                ->first();

            if ($existingByEndpoint) {
                return $existingByEndpoint;
            }
        }

        $token = $this->normalizedToken($payload['push_token'] ?? null);
        if ($token) {
            $existingByToken = JobNotificationDevice::query()
                ->where('push_token_hash', hash('sha256', $token))
                ->first();

            if ($existingByToken) {
                return $existingByToken;
            }
        }

        return JobNotificationDevice::query()
            ->where('installation_uuid', $payload['installation_uuid'])
            ->where('channel', $payload['channel'])
            ->where('platform', $payload['platform'])
            ->latest('id')
            ->first();
    }

    private function resolveActiveState(string $permissionStatus, array $payload): bool
    {
        if (in_array($permissionStatus, [JobAlertOptions::PERMISSION_DENIED, JobAlertOptions::PERMISSION_REVOKED, JobAlertOptions::PERMISSION_UNSUPPORTED], true)) {
            return false;
        }

        return filled($payload['push_endpoint'] ?? null) || filled($payload['push_token'] ?? null);
    }

    private function shouldRotateSecret(array $payload, JobNotificationDevice $device): bool
    {
        return blank(Arr::get($payload, 'public_id')) || blank(Arr::get($payload, 'device_secret'));
    }

    private function resolveProvider(string $channel): string
    {
        return $channel === JobAlertOptions::CHANNEL_MOBILE_PUSH
            ? JobAlertOptions::PROVIDER_ONESIGNAL
            : JobAlertOptions::PROVIDER_WEB_PUSH;
    }

    private function generatePublicId(): string
    {
        do {
            $publicId = 'JAD-'.strtoupper(Str::random(10));
        } while (JobNotificationDevice::query()->where('public_id', $publicId)->exists());

        return $publicId;
    }

    private function generateManagementSecret(): string
    {
        return Str::random(max(32, (int) config('jobs_alerts.management_secret_length', 48)));
    }

    private function normalizedEndpoint(?string $value): ?string
    {
        $normalized = trim((string) $value);

        return $normalized !== '' ? $normalized : null;
    }

    private function normalizedToken(?string $value): ?string
    {
        $normalized = trim((string) $value);

        return $normalized !== '' ? $normalized : null;
    }

    private function maskValue(?string $value): ?string
    {
        $raw = trim((string) $value);

        if ($raw === '') {
            return null;
        }

        if (Str::length($raw) <= 12) {
            return Str::mask($raw, '*', 2, max(1, Str::length($raw) - 4));
        }

        return Str::substr($raw, 0, 6).'***'.Str::substr($raw, -6);
    }
}
