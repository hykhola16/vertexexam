<?php

namespace App\Services\Jobs;

use App\Models\JobNotificationDelivery;
use Illuminate\Support\Str;

class JobNotificationTargetUrlService
{
    public function buildTrackedUrl(JobNotificationDelivery $delivery): string
    {
        if (! config('jobs_alerts.click_tracking_enabled', true)) {
            return $this->safeTargetOrFallback($delivery->campaign?->target_url);
        }

        return route('jobs.alerts.click', ['deliveryPublicId' => $delivery->public_id]);
    }

    public function safeTargetOrFallback(?string $targetUrl): string
    {
        return $this->isSafe($targetUrl) ? (string) $targetUrl : route('jobs.index');
    }

    public function isSafe(?string $targetUrl): bool
    {
        $targetUrl = trim((string) $targetUrl);

        if ($targetUrl === '') {
            return false;
        }

        if (Str::startsWith(Str::lower($targetUrl), ['javascript:', 'data:', 'file:', 'vbscript:'])) {
            return false;
        }

        $parts = parse_url($targetUrl);
        if ($parts === false) {
            return false;
        }

        $path = (string) ($parts['path'] ?? '');
        if (! Str::startsWith($path, '/jobs')) {
            return false;
        }

        if (! isset($parts['host'])) {
            return true;
        }

        $appHost = parse_url(config('app.url'), PHP_URL_HOST);

        return filled($appHost) && strcasecmp((string) $parts['host'], (string) $appHost) === 0;
    }
}
