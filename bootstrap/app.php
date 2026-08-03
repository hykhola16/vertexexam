<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Http\Middleware\TrustProxies;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->replace(TrustProxies::class, \App\Http\Middleware\TrustProxies::class);
        $middleware->append(\App\Http\Middleware\AttachRequestId::class);
        $middleware->append(\App\Http\Middleware\TrackApiPerformance::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->statefulApi();
        $middleware->validateCsrfTokens(except: [
            'payments/cashfree/webhook',
        ]);
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('partner/admin') || $request->is('partner/admin/*')
            ? route('partner.admin.login')
            : (($request->is('partner/dashboard') || $request->is('partner/dashboard/*'))
                ? route('partner.login')
                : (($request->is('admin') || $request->is('admin/*'))
                    ? route('admin.login')
                    : route('login'))));
        $middleware->alias([
            'admin' => \App\Http\Middleware\EnsureUserIsAdmin::class,
            'force-json' => \App\Http\Middleware\ForceJsonResponse::class,
            'impersonation.context' => \App\Http\Middleware\HandleAdminImpersonation::class,
            'impersonation.protected' => \App\Http\Middleware\BlockImpersonatedStudentSensitiveActions::class,
            'partner.auth' => \App\Http\Middleware\EnsurePartnerIsAuthenticated::class,
            'partner.guest' => \App\Http\Middleware\RedirectIfPartnerAuthenticated::class,
            'single.student.session' => \App\Http\Middleware\EnsureSingleStudentSession::class,
            'super_admin' => \App\Http\Middleware\EnsureUserIsSuperAdmin::class,
            'touch-last-seen' => \App\Http\Middleware\TouchAuthenticatedUserLastSeen::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(function (Request $request) {
            return $request->is('api/*') || $request->is('student-api/*') || $request->expectsJson();
        });

        $exceptions->render(function (\App\Exceptions\WeaknessAnalysisException $exception) {
            return response()->json($exception->toArray(), $exception->status());
        });
    })->create();
