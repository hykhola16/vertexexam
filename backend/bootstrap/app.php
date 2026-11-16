<?php

use App\Http\Middleware\AttachRequestId;
use App\Http\Middleware\RequireActiveAccount;
use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\RestoreBrowserBearerSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->prependToGroup('api', RestoreBrowserBearerSession::class);
        $middleware->appendToGroup('api', AttachRequestId::class);
        $middleware->alias([
            'permission'=>RequirePermission::class,
            'address.complete'=>\App\Http\Middleware\RequireStudentAddress::class,
            'account.active'=>RequireActiveAccount::class,
            'abilities'=>\Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request, \Throwable $e) => $request->is('api/*'));
        $exceptions->respond(function (Response $response) {
            // Never expose stack traces in production; bootstrap adds correlation IDs on error responses.
            if (request()->is('api/*')) {
                $id = request()->attributes->get('request_id');
                if (is_string($id)) $response->headers->set('X-Request-ID',$id);
            }
            return $response;
        });
    })
    ->create();
