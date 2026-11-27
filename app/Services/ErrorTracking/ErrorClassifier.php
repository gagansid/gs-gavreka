<?php

namespace App\Services\ErrorTracking;

use App\Models\ErrorSeverity;
use App\Services\SiteSettings;
use App\Support\SurfaceDomains;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\ViewException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Routing\Exception\RouteNotFoundException;

/**
 * Classifies exceptions and log entries into Gavreka source, category, severity code,
 * and decides whether noisy client-side errors should be filtered out.
 */
final class ErrorClassifier
{
    public static function httpStatus(\Throwable $e): ?int
    {
        if ($e instanceof HttpExceptionInterface) {
            return $e->getStatusCode();
        }
        if ($e instanceof AuthorizationException) {
            return 403;
        }
        if ($e instanceof TokenMismatchException) {
            return 419;
        }
        if ($e instanceof ModelNotFoundException) {
            return 404;
        }
        if ($e instanceof AuthenticationException) {
            return 401;
        }
        if ($e instanceof ValidationException) {
            return 422;
        }

        return null;
    }

    public static function shouldCaptureThrowable(\Throwable $e, ?Request $request = null, bool $force = false): bool
    {
        if ($force) {
            return true;
        }

        if ($e instanceof ValidationException || $e instanceof AuthenticationException) {
            return false;
        }

        $status = self::httpStatus($e);
        if ($status === 404) {
            return self::capture404Enabled();
        }

        if ($status !== null && $status < 500) {
            return in_array($status, [403, 405, 419, 429], true);
        }

        return true;
    }

    public static function classifySource(?Request $request = null, ?string $explicit = null): string
    {
        if ($explicit !== null && $explicit !== '') {
            return $explicit;
        }

        if ($request) {
            if ($request->is('webhooks/payments*')) {
                return 'webhook';
            }

            $host = strtolower((string) $request->getHost());
            $adminDomain = SurfaceDomains::adminDomain();
            $clientDomain = SurfaceDomains::clientDomain();

            if ($adminDomain !== null && $host === strtolower($adminDomain)) {
                return 'admin';
            }
            if ($clientDomain !== null && $host === strtolower($clientDomain)) {
                return 'client';
            }
            if ($request->is('admin') || $request->is('admin/*')) {
                return 'admin';
            }
            if ($request->is('client') || $request->is('client/*')) {
                return 'client';
            }
            if ($request->is('livewire*')) {
                $referer = (string) $request->headers->get('referer', '');
                if (str_contains($referer, '/client')) {
                    return 'client';
                }
                if (str_contains($referer, '/admin')) {
                    return 'admin';
                }
            }

            return 'public';
        }

        if (app()->runningInConsole()) {
            return 'cli';
        }

        return 'system';
    }

    public static function classifyCategory(string $exceptionClass, string $message, ?int $httpStatus, string $source): string
    {
        $lower = strtolower($exceptionClass.' '.$message);

        if ($source === 'payment' || $source === 'webhook' || str_contains($lower, 'paymentgateway') || str_contains($lower, 'midtrans') || str_contains($lower, 'xendit') || str_contains($lower, 'duitku') || str_contains($lower, 'tripay') || str_contains($lower, 'webhook signature')) {
            return 'payment';
        }

        if ($source === 'mail' || str_contains($lower, 'transportexception') || str_contains($lower, 'swift_') || str_contains($lower, 'smtp') || str_contains($lower, 'mailer')) {
            return 'mail';
        }

        if (str_contains($lower, 'queryexception') || str_contains($lower, 'pdoexception') || str_contains($lower, 'sqlstate') || str_contains($lower, 'sqlite') || str_contains($lower, 'database is locked')) {
            return 'database';
        }

        if (str_contains($lower, 'decryptexception') || str_contains($lower, 'authorizationexception') || str_contains($lower, 'accessdeniedhttpexception') || str_contains($lower, 'tokenmismatchexception') || str_contains($lower, 'turnstile') || in_array($httpStatus, [401, 403, 419], true)) {
            return 'auth';
        }

        if (str_contains($lower, 'filesystem') || str_contains($lower, 'unabletowrite') || str_contains($lower, 'permission denied') || str_contains($lower, 'client_private') || str_contains($lower, 'disk full') || str_contains($lower, 'no space left') || str_contains($lower, 'file_put_contents')) {
            return 'storage';
        }

        if (str_contains($lower, 'viewexception') || str_contains($lower, 'vitemanifestnotfound') || str_contains($lower, 'livewire') || str_contains($lower, 'blade')) {
            return 'view';
        }

        if (str_contains($lower, 'connectionexception') || str_contains($lower, 'curl error') || str_contains($lower, 'timed out') || str_contains($lower, 'getaddrinfo')) {
            return 'external';
        }

        if ($httpStatus !== null || str_contains($lower, 'httpexception') || str_contains($lower, 'routenotfound') || str_contains($lower, 'methodnotallowed') || str_contains($lower, 'throttlerequests')) {
            return 'http';
        }

        if (str_contains($lower, 'error') || str_contains($lower, 'exception')) {
            return 'runtime';
        }

        return 'unknown';
    }

    public static function classifySeverity(\Throwable $e, ?int $httpStatus, string $source, string $category): string
    {
        $messageLower = strtolower($e->getMessage());

        // Emergency: fatal PHP errors, memory exhaustion, or total DB/key outage.
        if (
            $e instanceof \ParseError
            || $e instanceof \CompileError
            || str_contains($messageLower, 'allowed memory size')
            || str_contains($messageLower, 'unable to open database file')
            || str_contains($messageLower, 'could not find driver')
            || str_contains($messageLower, 'connection refused') && $category === 'database'
            || str_contains($messageLower, 'no application encryption key')
        ) {
            return ErrorSeverity::CODE_EMERGENCY;
        }

        // Critical: database failures, payment/webhook failures, decrypt errors, PHP Engine Errors, 5xx in admin/client.
        if (
            $e instanceof QueryException
            || $e instanceof \PDOException
            || $e instanceof DecryptException
            || $e instanceof \Error
            || $category === 'payment'
            || (($httpStatus === null || $httpStatus >= 500) && in_array($source, ['admin', 'client', 'webhook', 'payment'], true))
        ) {
            return ErrorSeverity::CODE_CRITICAL;
        }

        // Notice: optional 404 tracking.
        if ($httpStatus === 404 || $e instanceof NotFoundHttpException || $e instanceof ModelNotFoundException) {
            return ErrorSeverity::CODE_NOTICE;
        }

        // Warning: 403, 405, 419, 429 client/security anomalies.
        if (
            in_array($httpStatus, [403, 405, 419, 429], true)
            || $e instanceof AuthorizationException
            || $e instanceof AccessDeniedHttpException
            || $e instanceof TokenMismatchException
            || $e instanceof ThrottleRequestsException
            || $e instanceof MethodNotAllowedHttpException
        ) {
            return ErrorSeverity::CODE_WARNING;
        }

        // Mail/view/external/general 5xx exceptions default to Error.
        if (
            $e instanceof TransportExceptionInterface
            || $e instanceof ViewException
            || $e instanceof RouteNotFoundException
            || $e instanceof ConnectionException
            || $httpStatus === null
            || $httpStatus >= 500
        ) {
            return ErrorSeverity::CODE_ERROR;
        }

        return ErrorSeverity::CODE_WARNING;
    }

    public static function classifyLogSeverity(string $psrLevel): ?string
    {
        return match (strtolower(trim($psrLevel))) {
            'emergency', 'alert' => ErrorSeverity::CODE_EMERGENCY,
            'critical' => ErrorSeverity::CODE_CRITICAL,
            'error' => ErrorSeverity::CODE_ERROR,
            'warning' => ErrorSeverity::CODE_WARNING,
            'notice' => ErrorSeverity::CODE_NOTICE,
            default => null,
        };
    }

    public static function buildTitle(string $exceptionClass, string $sanitizedMessage, ?int $httpStatus = null): string
    {
        $shortClass = class_basename($exceptionClass);
        $firstLine = trim(strtok($sanitizedMessage, "\r\n") ?: '');

        if ($httpStatus !== null && $firstLine === '') {
            return sprintf('HTTP %d (%s)', $httpStatus, $shortClass);
        }

        if ($firstLine === '') {
            return $shortClass !== '' ? $shortClass : 'System Error';
        }

        $prefix = $httpStatus !== null ? "HTTP {$httpStatus} · " : ($shortClass !== '' && ! str_starts_with($shortClass, 'Log:') ? "{$shortClass}: " : '');

        return Str::limit($prefix.$firstLine, 240, '…');
    }

    private static function capture404Enabled(): bool
    {
        try {
            return (bool) app(SiteSettings::class)->get('error_log_capture_404', false);
        } catch (\Throwable) {
            return false;
        }
    }
}
