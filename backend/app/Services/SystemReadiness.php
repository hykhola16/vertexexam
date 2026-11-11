<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class SystemReadiness
{
    public function inspect(): array
    {
        $checks = [];
        try {
            DB::select('SELECT 1 AS health');
            $checks['database'] = 'ok';
        } catch (Throwable $e) {
            report($e);
            $checks['database'] = 'unavailable';
        }
        try {
            $probe = 'readiness:'.Str::random(16);
            Cache::put($probe, 'ok', 30);
            $ok = Cache::get($probe) === 'ok';
            Cache::forget($probe);
            $checks['cache'] = $ok ? 'ok' : 'unavailable';
        } catch (Throwable $e) {
            report($e);
            $checks['cache'] = 'unavailable';
        }
        try {
            $probe = 'health/'.Str::random(16).'.txt';
            $ok = Storage::disk('local')->put($probe, 'ok');
            $ok = $ok && Storage::disk('local')->exists($probe);
            Storage::disk('local')->delete($probe);
            $checks['storage'] = $ok ? 'ok' : 'unavailable';
        } catch (Throwable $e) {
            report($e);
            $checks['storage'] = 'unavailable';
        }
        $checks['queue_heartbeat'] = Cache::get('foundation:queue-heartbeat') ? 'observed' : 'not_observed';
        $checks['scheduler_heartbeat'] = Cache::get('foundation:scheduler-heartbeat') ? 'observed' : 'not_observed';
        // A readiness response for production must not report success when the OTP worker
        // or scheduler is not running (health/liveness remains a separate public endpoint).
        return ['ready'=>$checks['database'] === 'ok' && $checks['cache'] === 'ok' && $checks['storage'] === 'ok'
                && $checks['queue_heartbeat'] === 'observed' && $checks['scheduler_heartbeat'] === 'observed',
            'checks'=>$checks,'observed_at'=>now()->toIso8601String()];
    }
}
