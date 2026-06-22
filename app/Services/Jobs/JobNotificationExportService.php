<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationDelivery;
use App\Models\JobNotificationDevice;
use App\Models\JobNotificationOperationalAlert;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JobNotificationExportService
{
    public function stream(string $type, array $filters = []): StreamedResponse
    {
        $filename = 'jobs-notifications-'.$type.'-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($type, $filters): void {
            $handle = fopen('php://output', 'w');

            match ($type) {
                'device-health' => $this->writeDeviceHealth($handle, $filters),
                'delivery-failures' => $this->writeDeliveryFailures($handle, $filters),
                'operational-alerts' => $this->writeOperationalAlerts($handle, $filters),
                default => $this->writeDeliveryFailures($handle, $filters),
            };

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function writeDeviceHealth($handle, array $filters = []): void
    {
        fputcsv($handle, ['Device Public ID', 'Channel', 'Provider', 'Platform', 'Permission', 'Status', 'Failure Count', 'Last Seen']);

        JobNotificationDevice::query()
            ->when(! empty($filters['from']), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->orderByDesc('last_seen_at')
            ->chunkById(200, function ($devices) use ($handle): void {
                foreach ($devices as $device) {
                    fputcsv($handle, [
                        $device->public_id,
                        $device->channel,
                        $device->provider,
                        $device->platform,
                        $device->permission_status,
                        $device->is_active ? 'active' : 'disabled',
                        $device->failure_count,
                        optional($device->last_seen_at)->toDateTimeString(),
                    ]);
                }
            });
    }

    private function writeDeliveryFailures($handle, array $filters = []): void
    {
        fputcsv($handle, ['Delivery Public ID', 'Campaign Public ID', 'Channel', 'Provider', 'Failure Category', 'Retryable', 'Response Code', 'Last Attempt']);

        JobNotificationDelivery::query()
            ->with('campaign')
            ->whereNotNull('failure_category')
            ->when(! empty($filters['from']), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->orderByDesc('last_attempt_at')
            ->chunkById(200, function ($deliveries) use ($handle): void {
                foreach ($deliveries as $delivery) {
                    fputcsv($handle, [
                        $delivery->public_id,
                        $delivery->campaign?->public_id,
                        $delivery->channel,
                        $delivery->provider,
                        $delivery->failure_category,
                        $delivery->is_retryable ? 'yes' : 'no',
                        $delivery->response_code,
                        optional($delivery->last_attempt_at)->toDateTimeString(),
                    ]);
                }
            });
    }

    private function writeOperationalAlerts($handle, array $filters = []): void
    {
        fputcsv($handle, ['Alert Public ID', 'Severity', 'Type', 'Provider', 'Channel', 'Status', 'Triggered At', 'Resolved At']);

        JobNotificationOperationalAlert::query()
            ->when(! empty($filters['from']), fn ($query) => $query->whereDate('triggered_at', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($query) => $query->whereDate('triggered_at', '<=', $filters['to']))
            ->orderByDesc('triggered_at')
            ->chunkById(200, function ($alerts) use ($handle): void {
                foreach ($alerts as $alert) {
                    fputcsv($handle, [
                        $alert->public_id,
                        $alert->severity,
                        $alert->alert_type,
                        $alert->provider,
                        $alert->channel,
                        $alert->status,
                        optional($alert->triggered_at)->toDateTimeString(),
                        optional($alert->resolved_at)->toDateTimeString(),
                    ]);
                }
            });
    }
}
