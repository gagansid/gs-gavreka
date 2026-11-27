<?php

namespace App\Services\ErrorTracking;

use App\Filament\Pages\Operations;
use App\Filament\Pages\PermissionMatrix;
use App\Filament\Pages\SiteSettings;
use App\Filament\Resources\PaymentGatewayResource;
use App\Models\SystemErrorLog;

/**
 * Local, deterministic, secret-free diagnostic remediation engine tailored for Laravel + Gavreka.
 * Evaluates 18 structured rules and renders bilingual (ID/EN) actionable repair guidance.
 */
class ErrorAdvisor
{
    /**
     * Match exception/log facts to a diagnostic rule and safe rendering parameters.
     *
     * @param  array{
     *   exception_class?: ?string,
     *   error_code?: ?string,
     *   http_status?: ?int,
     *   message?: ?string,
     *   file_path?: ?string,
     *   file_line?: ?int,
     *   source?: ?string,
     *   category?: ?string
     * }  $facts
     * @return array{rule: string, confidence: string, params: array<string, mixed>}
     */
    public function diagnose(array $facts): array
    {
        $class = (string) ($facts['exception_class'] ?? '');
        $code = (string) ($facts['error_code'] ?? '');
        $message = (string) ($facts['message'] ?? '');
        $httpStatus = isset($facts['http_status']) ? (int) $facts['http_status'] : null;
        $source = (string) ($facts['source'] ?? 'system');
        $category = (string) ($facts['category'] ?? 'unknown');
        $filePath = (string) ($facts['file_path'] ?? '');
        $fileLine = isset($facts['file_line']) ? (int) $facts['file_line'] : null;

        $haystack = strtolower($class.' '.$code.' '.$message.' '.$filePath);

        $location = $filePath !== '' ? ($fileLine ? "{$filePath}:{$fileLine}" : $filePath) : '—';
        $params = [
            'location' => $location,
            'exception' => class_basename($class) ?: 'Error',
            'http_status' => $httpStatus ? (string) $httpStatus : '—',
            'source' => $source,
            'category' => $category,
        ];

        // 1. Missing DB table / unrun migration.
        if (str_contains($haystack, 'no such table') || str_contains($haystack, 'base table or view not found') || str_contains($haystack, 'sqlstate[42s02]')) {
            return ['rule' => 'db.table_missing', 'confidence' => 'high', 'params' => $params];
        }

        // 2. SQLite locked / busy timeout.
        if (str_contains($haystack, 'database is locked') || str_contains($haystack, 'sqlite_busy') || str_contains($haystack, 'general error: 5')) {
            return ['rule' => 'db.locked', 'confidence' => 'high', 'params' => $params];
        }

        // 3. Unique constraint violation.
        if (str_contains($haystack, 'unique constraint failed') || str_contains($haystack, 'duplicate entry') || str_contains($haystack, 'sqlstate[23000]') && str_contains($haystack, '1062')) {
            return ['rule' => 'db.constraint_unique', 'confidence' => 'high', 'params' => $params];
        }

        // 4. Foreign key constraint violation.
        if (str_contains($haystack, 'foreign key constraint failed') || str_contains($haystack, 'cannot delete or update a parent row') || str_contains($haystack, 'cannot add or update a child row')) {
            return ['rule' => 'db.constraint_foreign', 'confidence' => 'high', 'params' => $params];
        }

        // 5. DB connection / driver failure.
        if (
            str_contains($haystack, 'unable to open database file')
            || str_contains($haystack, 'could not find driver')
            || (str_contains($haystack, 'connection refused') && ($category === 'database' || str_contains($haystack, 'sqlstate') || str_contains($haystack, 'pdo')))
            || str_contains($haystack, 'sqlstate[hy000] [2002]')
            || str_contains($haystack, 'access denied for user')
        ) {
            return ['rule' => 'db.connection_failed', 'confidence' => 'high', 'params' => $params];
        }

        // 6. Encryption / APP_KEY mismatch.
        if (str_contains($haystack, 'decryptexception') || str_contains($haystack, 'mac is invalid') || str_contains($haystack, 'the payload is invalid') || str_contains($haystack, 'no application encryption key')) {
            return ['rule' => 'security.decrypt_or_key', 'confidence' => 'high', 'params' => $params];
        }

        // 7. Vite asset manifest missing.
        if (str_contains($haystack, 'vitemanifestnotfound') || str_contains($haystack, 'vite manifest not found') || str_contains($haystack, 'build/manifest.json')) {
            return ['rule' => 'assets.vite_manifest', 'confidence' => 'high', 'params' => $params];
        }

        // 8. SMTP / Mail transport failure.
        if ($category === 'mail' || str_contains($haystack, 'transportexception') || str_contains($haystack, 'failed to authenticate on smtp') || str_contains($haystack, 'connection could not be established with host') || str_contains($haystack, 'starttls')) {
            return ['rule' => 'mail.smtp_transport', 'confidence' => 'high', 'params' => $params];
        }

        // 9. Payment Gateway / Webhook signature & API failure.
        if ($category === 'payment' || $source === 'webhook' || $source === 'payment' || str_contains($haystack, 'midtrans') || str_contains($haystack, 'xendit') || str_contains($haystack, 'duitku') || str_contains($haystack, 'tripay') || str_contains($haystack, 'webhook')) {
            return ['rule' => 'payment.gateway_or_webhook', 'confidence' => 'high', 'params' => $params];
        }

        // 10. Storage / filesystem permission or disk issue.
        if (
            $category === 'storage'
            || str_contains($haystack, 'permission denied')
            || str_contains($haystack, 'unable to write')
            || str_contains($haystack, 'failed to open stream')
            || str_contains($haystack, 'no space left on device')
            || str_contains($haystack, 'client_private')
        ) {
            return ['rule' => 'storage.permission_or_missing', 'confidence' => 'high', 'params' => $params];
        }

        // 11. CSRF / Session 419 mismatch (often subdomain/cookie configuration).
        if ($httpStatus === 419 || str_contains($haystack, 'tokenmismatchexception') || str_contains($haystack, 'csrf token mismatch')) {
            return ['rule' => 'http.csrf_mismatch', 'confidence' => 'high', 'params' => $params];
        }

        // 12. Authorization / 403 Forbidden.
        if ($httpStatus === 403 || str_contains($haystack, 'authorizationexception') || str_contains($haystack, 'accessdeniedhttpexception') || str_contains($haystack, 'this action is unauthorized')) {
            return ['rule' => 'http.forbidden', 'confidence' => 'high', 'params' => $params];
        }

        // 13. Rate limit / 429 Too Many Requests.
        if ($httpStatus === 429 || str_contains($haystack, 'throttlerequests') || str_contains($haystack, 'too many attempts')) {
            return ['rule' => 'http.rate_limited', 'confidence' => 'high', 'params' => $params];
        }

        // 14. Route not found / Method not allowed / 404.
        if ($httpStatus === 405 || $httpStatus === 404 || str_contains($haystack, 'routenotfoundexception') || str_contains($haystack, 'methodnotallowedhttpexception') || str_contains($haystack, 'notfoundhttpexception') || str_contains($haystack, 'modelnotfoundexception')) {
            return ['rule' => 'http.route_or_method', 'confidence' => 'medium', 'params' => $params];
        }

        // 15. Blade / Livewire view rendering errors.
        if ($category === 'view' || str_contains($haystack, 'viewexception') || str_contains($haystack, 'livewire') || str_contains($haystack, 'undefined variable') && str_contains($haystack, 'blade')) {
            return ['rule' => 'view.blade_or_livewire', 'confidence' => 'medium', 'params' => $params];
        }

        // 16. External HTTP timeout / DNS / WhatsApp / Turnstile failure.
        if ($category === 'external' || str_contains($haystack, 'connectionexception') || str_contains($haystack, 'curl error') || str_contains($haystack, 'timed out') || str_contains($haystack, 'getaddrinfo') || str_contains($haystack, 'turnstile') || str_contains($haystack, 'whatsapp')) {
            return ['rule' => 'external.http_timeout', 'confidence' => 'medium', 'params' => $params];
        }

        // 17. PHP Runtime / Memory / TypeError / Undefined key or null dereference.
        if (
            str_contains($haystack, 'allowed memory size')
            || str_contains($haystack, 'maximum execution time')
            || str_contains($haystack, 'typeerror')
            || str_contains($haystack, 'errorexception')
            || str_contains($haystack, 'undefined array key')
            || str_contains($haystack, 'attempt to read property')
            || str_contains($haystack, 'on null')
            || str_contains($haystack, 'call to undefined')
            || str_contains($haystack, 'parseerror')
        ) {
            return ['rule' => 'php.runtime_or_memory', 'confidence' => 'medium', 'params' => $params];
        }

        // 18. Structured generic triage fallback.
        return ['rule' => 'generic.triage', 'confidence' => 'low', 'params' => $params];
    }

    public function present(SystemErrorLog $log, ?string $locale = null): ErrorSuggestion
    {
        $locale = $locale ?: app()->getLocale();
        $rule = $log->suggestion_rule;
        $confidence = $log->suggestion_confidence;
        $params = is_array($log->suggestion_params) ? $log->suggestion_params : [];

        if (blank($rule)) {
            $diagnosed = $this->diagnose([
                'exception_class' => $log->exception_class,
                'error_code' => $log->error_code,
                'http_status' => $log->http_status,
                'message' => $log->message,
                'file_path' => $log->file_path,
                'file_line' => $log->file_line,
                'source' => $log->source,
                'category' => $log->category,
            ]);
            $rule = $diagnosed['rule'];
            $confidence = $diagnosed['confidence'];
            $params = $diagnosed['params'];
        }

        $key = 'error_logs.suggestions.'.$rule;
        $entry = __($key, [], $locale);
        if (! is_array($entry)) {
            $rule = 'generic.triage';
            $confidence = 'low';
            $entry = __('error_logs.suggestions.generic.triage', [], $locale);
        }

        $replace = [
            ':location' => (string) ($params['location'] ?? $log->fileLocation() ?? '—'),
            ':exception' => (string) ($params['exception'] ?? class_basename((string) $log->exception_class) ?: 'Error'),
            ':http_status' => (string) ($params['http_status'] ?? ($log->http_status ? (string) $log->http_status : '—')),
            ':source' => __('error_logs.sources.'.($log->source ?: 'system'), [], $locale),
            ':category' => __('error_logs.categories.'.($log->category ?: 'unknown'), [], $locale),
        ];

        $interpolate = fn (string $text): string => strtr($text, $replace);

        $steps = array_values(array_map(
            fn ($step) => $interpolate((string) $step),
            is_array($entry['steps'] ?? null) ? $entry['steps'] : []
        ));

        [$relatedLabel, $relatedUrl] = $this->resolveRelatedArea($rule, $locale);

        return new ErrorSuggestion(
            ruleCode: (string) $rule,
            confidence: in_array($confidence, ['high', 'medium', 'low'], true) ? (string) $confidence : 'low',
            title: $interpolate((string) ($entry['title'] ?? '')),
            probableCause: $interpolate((string) ($entry['cause'] ?? '')),
            steps: $steps,
            verification: $interpolate((string) ($entry['verification'] ?? '')),
            relatedRouteLabel: $relatedLabel,
            relatedRouteUrl: $relatedUrl,
        );
    }

    /**
     * Resolve a safe internal admin shortcut for the rule, gated strictly by current user permissions.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function resolveRelatedArea(string $rule, string $locale): array
    {
        try {
            return match ($rule) {
                'mail.smtp_transport', 'external.http_timeout' => SiteSettings::canAccess()
                    ? [__('error_logs.related.site_settings', [], $locale), SiteSettings::getUrl()]
                    : [null, null],
                'payment.gateway_or_webhook' => PaymentGatewayResource::canViewAny()
                    ? [__('error_logs.related.payment_gateways', [], $locale), PaymentGatewayResource::getUrl('index')]
                    : [null, null],
                'http.forbidden' => PermissionMatrix::canAccess()
                    ? [__('error_logs.related.permission_matrix', [], $locale), PermissionMatrix::getUrl()]
                    : [null, null],
                'db.table_missing', 'db.connection_failed', 'storage.permission_or_missing', 'assets.vite_manifest', 'security.decrypt_or_key', 'generic.triage' => Operations::canAccess()
                    ? [__('error_logs.related.operations', [], $locale), Operations::getUrl()]
                    : [null, null],
                default => [null, null],
            };
        } catch (\Throwable) {
            return [null, null];
        }
    }
}
