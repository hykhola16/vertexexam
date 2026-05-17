<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MobileAppErrorReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class MobileRuntimeErrorReportController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'platform' => ['nullable', 'string', 'max:20'],
            'severity' => ['nullable', 'string', 'max:20'],
            'category' => ['nullable', 'string', 'max:80'],
            'screen' => ['nullable', 'string', 'max:80'],
            'action' => ['nullable', 'string', 'max:120'],
            'app_version' => ['nullable', 'string', 'max:40'],
            'app_build' => ['nullable', 'string', 'max:40'],
            'release_channel' => ['nullable', 'string', 'max:40'],
            'error_class' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:4000'],
            'stack_trace' => ['nullable', 'string', 'max:65000'],
            'context' => ['nullable', 'array'],
            'device' => ['nullable', 'array'],
        ]);

        $platform = Str::lower(trim((string) ($data['platform'] ?? 'android')));
        if (! in_array($platform, ['android', 'ios', 'web'], true)) {
            $platform = 'android';
        }

        $severity = Str::lower(trim((string) ($data['severity'] ?? 'error')));
        if (! in_array($severity, ['warning', 'error', 'fatal'], true)) {
            $severity = 'error';
        }

        $category = trim((string) ($data['category'] ?? 'runtime_error')) ?: 'runtime_error';
        $fingerprint = hash('sha256', implode('|', [
            $platform,
            $category,
            trim((string) ($data['error_class'] ?? '')),
            trim((string) ($data['message'] ?? '')),
            trim((string) ($data['screen'] ?? '')),
            trim((string) ($data['action'] ?? '')),
            trim((string) ($data['app_version'] ?? '')),
            trim((string) ($data['app_build'] ?? '')),
        ]));

        $now = Carbon::now();
        $user = $request->user('sanctum');

        $report = MobileAppErrorReport::query()
            ->where('fingerprint', $fingerprint)
            ->where('platform', $platform)
            ->where('reviewed_at', null)
            ->where('last_seen_at', '>=', $now->copy()->subDays(7))
            ->latest('id')
            ->first();

        if ($report) {
            $report->fill([
                'user_id' => $user?->id,
                'severity' => $severity,
                'category' => $category,
                'screen' => $data['screen'] ?? null,
                'action' => $data['action'] ?? null,
                'app_version' => $data['app_version'] ?? null,
                'app_build' => $data['app_build'] ?? null,
                'release_channel' => $data['release_channel'] ?? null,
                'error_class' => $data['error_class'] ?? null,
                'message' => $data['message'],
                'stack_trace' => $data['stack_trace'] ?? null,
                'context' => $data['context'] ?? null,
                'device' => $data['device'] ?? null,
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 65535, ''),
                'last_seen_at' => $now,
            ]);
            $report->occurrence_count++;
            $report->save();
        } else {
            $report = MobileAppErrorReport::query()->create([
                'user_id' => $user?->id,
                'platform' => $platform,
                'severity' => $severity,
                'category' => $category,
                'fingerprint' => $fingerprint,
                'screen' => $data['screen'] ?? null,
                'action' => $data['action'] ?? null,
                'app_version' => $data['app_version'] ?? null,
                'app_build' => $data['app_build'] ?? null,
                'release_channel' => $data['release_channel'] ?? null,
                'error_class' => $data['error_class'] ?? null,
                'message' => $data['message'],
                'stack_trace' => $data['stack_trace'] ?? null,
                'context' => $data['context'] ?? null,
                'device' => $data['device'] ?? null,
                'ip_address' => $request->ip(),
                'user_agent' => Str::limit((string) $request->userAgent(), 65535, ''),
                'occurrence_count' => 1,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
            ]);
        }

        return response()->json([
            'status' => 'ok',
            'report_id' => $report->id,
            'occurrence_count' => $report->occurrence_count,
        ], 202);
    }
}
