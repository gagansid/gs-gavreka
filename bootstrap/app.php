<?php

use App\Http\Middleware\EnforceDomainSurface;
use App\Http\Middleware\RecordWebsiteVisit;
use App\Http\Middleware\WebsiteContext;
use App\Http\Responses\PublicError;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [EnforceDomainSurface::class, WebsiteContext::class, RecordWebsiteVisit::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(fn ($response, $exception, $request) => app(PublicError::class)($response, $request));
        $exceptions->dontFlash([
            'form_token',
            'website',
            'cf-turnstile-response',
            'turnstileToken',
            'turnstile_secret_key',
            'data.turnstile_secret_key',
            'whatsapp_token',
            'data.whatsapp_token',
            'recovery_code',
            'data.recovery_code',
            'token',
            'plain_url',
        ]);
    })->create();
