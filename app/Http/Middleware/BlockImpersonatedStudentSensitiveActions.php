<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockImpersonatedStudentSensitiveActions
{
    public function handle(Request $request, Closure $next): Response
    {
        $impersonation = $request->session()->get('admin_impersonation');

        if (! is_array($impersonation) || empty($impersonation['active'])) {
            return $next($request);
        }

        $message = 'Admin impersonation is view-only for profile, password, and delete-account actions. Exit the student session to make protected changes.';

        if ($request->expectsJson() || $request->is('student-api/*')) {
            return new JsonResponse(['message' => $message], 403);
        }

        return redirect()
            ->back()
            ->withErrors(['impersonation' => $message]);
    }
}
