<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class TrackApiPerformance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->shouldTrack($request)) {
            return $next($request);
        }

        $startedAt = hrtime(true);
        $response = $next($request);
        $durationMs = round((hrtime(true) - $startedAt) / 1_000_000, 2);
        $slowThreshold = (int) config('observability.api_latency.slow_threshold_ms', 1500);
        $isSlow = $durationMs >= $slowThreshold;

        if ($isSlow || $this->shouldSample((float) config('observability.api_latency.sample_rate', 1))) {
            $logger = $this->logger();
            $logger->info('api.request.metric', [
                'request_id' => $request->attributes->get('request_id'),
                'method' => $request->method(),
                'path' => '/'.ltrim($request->path(), '/'),
                'route_name' => optional($request->route())->getName(),
                'status' => $response->getStatusCode(),
                'duration_ms' => $durationMs,
                'slow' => $isSlow,
                'ip' => $request->ip(),
            ]);
        }

        return $response;
    }

    private function shouldTrack(Request $request): bool
    {
        return (bool) config('observability.api_latency.enabled', true)
            && ($request->is('api/*') || $request->is('student-api/*'));
    }

    private function shouldSample(float $sampleRate): bool
    {
        if ($sampleRate >= 1) {
            return true;
        }

        if ($sampleRate <= 0) {
            return false;
        }

        return random_int(1, 10_000) <= (int) round($sampleRate * 10_000);
    }

    private function logger(): mixed
    {
        $channel = trim((string) config('observability.api_latency.log_channel'));

        return $channel !== '' ? Log::channel($channel) : Log::getFacadeRoot();
    }
}
