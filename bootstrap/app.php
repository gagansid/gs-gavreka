<?php

use App\Http\Middleware\EnforceDomainSurface;
use App\Http\Middleware\RecordWebsiteVisit;
use App\Http\Middleware\WebsiteContext;
use App\Http\Responses\PublicError;
use App\Services\ErrorTracking\ErrorRecorder;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Listeners are registered explicitly in AppServiceProvider; discovery would register subscribers twice.
    ->withEvents(discover: false)
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [EnforceDomainSurface::class, WebsiteContext::class, RecordWebsiteVisit::class]);
        $middleware->validateCsrfTokens(except: ['webhooks/payments/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->reportable(function (Throwable $e): void {
            app(ErrorRecorder::class)->captureThrowable($e);
        });
        $exceptions->respond(fn ($response, $exception, $request) => app(PublicError::class)($response, $request));
        $exceptions->dontFlash([
            'form_token',
            'website',
            'cf-turnstile-response',
            'turnstileToken',
            'turnstile_secret_key',
            'data.turnstile_secret_key',
            'smtp_password',
            'data.smtp_password',
            'whatsapp_token',
            'data.whatsapp_token',
            'recovery_code',
            'data.recovery_code',
            'token',
            'plain_url',
            'sandbox_server_key',
            'data.sandbox_server_key',
            'sandbox_webhook_secret',
            'data.sandbox_webhook_secret',
            'production_server_key',
            'data.production_server_key',
            'production_webhook_secret',
            'data.production_webhook_secret',
            'sandbox_client_key',
            'data.sandbox_client_key',
            'production_client_key',
            'data.production_client_key',
        ]);
    })->create();
