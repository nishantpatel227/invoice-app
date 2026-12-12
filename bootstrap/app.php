<?php

use App\Http\Middleware\EnsureTeamCanUse;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrackDevice;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            TrackDevice::class,
            SecurityHeaders::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // `feature:reports` etc.: the open team's plan must include it (config/plans.php)
        $middleware->alias(['feature' => EnsureTeamCanUse::class]);

        // Stripe can't send a CSRF token; the webhook checks Stripe's signature instead
        $middleware->validateCsrfTokens(except: ['stripe/webhook/*', 'stripe/billing-webhook']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Error pages in the app's style. With APP_DEBUG on, server errors still show the stack trace.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            $status = $response->getStatusCode();

            if (! in_array($status, [403, 404, 419, 429, 500, 503], true)
                || ($status >= 500 && $status !== 503 && config('app.debug'))
                || ($request->expectsJson() && ! $request->header('X-Inertia'))) {
                return $response;
            }

            return Inertia::render('Error', ['status' => $status, 'appVersion' => config('app.version')])
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();
