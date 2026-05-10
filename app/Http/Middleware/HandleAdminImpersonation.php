<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class HandleAdminImpersonation
{
    public function handle(Request $request, Closure $next): Response
    {
        $impersonation = $request->session()->get('admin_impersonation');

        if (! is_array($impersonation) || empty($impersonation['active'])) {
            return $next($request);
        }

        $expiresAt = data_get($impersonation, 'expires_at');
        $studentId = (int) data_get($impersonation, 'student_id');

        if (! $expiresAt || now()->lt(Carbon::parse($expiresAt))) {
            return $next($request);
        }

        return $this->restoreAdminSession($request, $studentId, 'Impersonation session expired automatically.');
    }

    protected function restoreAdminSession(Request $request, int $studentId, string $message): Response
    {
        $impersonation = (array) $request->session()->get('admin_impersonation', []);
        $adminId = (int) data_get($impersonation, 'admin_id');
        $logId = data_get($impersonation, 'log_id');

        if ($logId) {
            \App\Models\AdminImpersonationLog::query()
                ->whereKey($logId)
                ->whereNull('ended_at')
                ->update([
                    'ended_at' => now(),
                    'meta->ended_reason' => 'expired',
                ]);
        }

        $request->session()->forget('admin_impersonation');

        if ($adminId > 0) {
            $admin = User::query()->find($adminId);
            if ($admin?->isAdmin()) {
                Auth::guard('web')->login($admin);
                $request->session()->regenerate();
            }
        }

        if ($request->expectsJson() || $request->is('student-api/*')) {
            return new JsonResponse([
                'message' => $message,
                'redirect' => route('admin.students.show', $studentId),
            ], 409);
        }

        return redirect()
            ->route('admin.students.show', $studentId)
            ->with('status', $message);
    }
}
