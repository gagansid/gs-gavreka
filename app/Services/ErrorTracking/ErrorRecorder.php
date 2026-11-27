<?php

namespace App\Services\ErrorTracking;

use App\Models\ErrorSeverity;
use App\Models\ErrorStatus;
use App\Models\SystemErrorLog;
use App\Models\SystemErrorOccurrence;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Fail-safe, anti-recursion system error recorder.
 * Deduplicates recurring errors by fingerprint, logs per-occurrence history with burst protection,
 * auto-reopens resolved issues on regression, and never leaks secrets or breaks caller flows.
 */
class ErrorRecorder
{
    public const MAX_OCCURRENCES_PER_LOG = 100;

    public const MAX_OCCURRENCES_PER_MINUTE = 10;

    private static bool $recording = false;

    /** @var \WeakMap<\Throwable, true>|null */
    private static ?\WeakMap $capturedThrowables = null;

    public function __construct(
        private readonly ErrorAdvisor $advisor,
        private readonly ErrorAlertNotifier $notifier,
    ) {}

    public static function resetGuards(): void
    {
        self::$recording = false;
        self::$capturedThrowables = null;
    }

    public static function isRecording(): bool
    {
        return self::$recording;
    }

    /**
     * @param  array<string, mixed>  $extraContext
     */
    public function captureThrowable(
        \Throwable $e,
        array $extraContext = [],
        ?string $explicitSource = null,
        bool $force = false,
        ?Request $request = null,
    ): ?SystemErrorLog {
        if (self::$recording) {
            return null;
        }

        if (self::wasAlreadyCaptured($e)) {
            return null;
        }

        $request ??= $this->currentRequest();
        if (! ErrorClassifier::shouldCaptureThrowable($e, $request, $force)) {
            return null;
        }

        self::markCaptured($e);

        return $this->runGuarded(function () use ($e, $extraContext, $explicitSource, $request): ?SystemErrorLog {
            $httpStatus = ErrorClassifier::httpStatus($e);
            $source = ErrorClassifier::classifySource($request, $explicitSource);
            $exceptionClass = $e::class;
            $rawMessage = $e->getMessage();
            $sanitizedMessage = ErrorSanitizer::sanitizeString($rawMessage !== '' ? $rawMessage : class_basename($exceptionClass), 4000);
            $category = ErrorClassifier::classifyCategory($exceptionClass, $rawMessage, $httpStatus, $source);
            $severityCode = ErrorClassifier::classifySeverity($e, $httpStatus, $source, $category);
            $filePath = ErrorSanitizer::relativePath($e->getFile());
            $fileLine = $e->getLine() > 0 ? $e->getLine() : null;
            $frames = ErrorSanitizer::formatTrace($e);
            $errorCode = $e->getCode() !== 0 && $e->getCode() !== '' ? Str::limit((string) $e->getCode(), 64, '') : null;

            return $this->persist([
                'identifier' => $exceptionClass,
                'exception_class' => $exceptionClass,
                'error_code' => $errorCode,
                'http_status' => $httpStatus,
                'source' => $source,
                'category' => $category,
                'severity_code' => $severityCode,
                'title' => ErrorClassifier::buildTitle($exceptionClass, $sanitizedMessage, $httpStatus),
                'message' => $sanitizedMessage,
                'file_path' => $filePath,
                'file_line' => $fileLine,
                'stack_trace' => json_encode($frames, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null,
                'request' => $request,
                'extra_context' => $extraContext,
            ]);
        });
    }

    /**
     * Capture structured warnings/errors emitted via Laravel's Log facade (MessageLogged).
     *
     * @param  array<string, mixed>  $context
     */
    public function captureLog(
        string $level,
        string $message,
        array $context = [],
        ?string $explicitSource = null,
        ?Request $request = null,
    ): ?SystemErrorLog {
        if (self::$recording) {
            return null;
        }

        // If the log entry wraps an exception, delegate to captureThrowable (which deduplicates via WeakMap).
        if (isset($context['exception']) && $context['exception'] instanceof \Throwable) {
            $exception = $context['exception'];
            unset($context['exception']);

            return $this->captureThrowable($exception, $context, $explicitSource, false, $request);
        }

        // Skip internal recorder fallback messages to avoid loops.
        if (! empty($context['_error_tracker_internal'])) {
            return null;
        }

        $severityCode = ErrorClassifier::classifyLogSeverity($level);
        if ($severityCode === null) {
            return null;
        }

        $request ??= $this->currentRequest();

        return $this->runGuarded(function () use ($level, $message, $context, $severityCode, $explicitSource, $request): ?SystemErrorLog {
            $source = ErrorClassifier::classifySource($request, $explicitSource);
            $identifier = 'Log:'.ucfirst(strtolower($level));
            $sanitizedMessage = ErrorSanitizer::sanitizeString($message, 4000);
            if ($sanitizedMessage === '') {
                return null;
            }
            $category = ErrorClassifier::classifyCategory($identifier, $message, null, $source);

            return $this->persist([
                'identifier' => $identifier,
                'exception_class' => $identifier,
                'error_code' => strtoupper($level),
                'http_status' => null,
                'source' => $source,
                'category' => $category,
                'severity_code' => $severityCode,
                'title' => ErrorClassifier::buildTitle($identifier, $sanitizedMessage, null),
                'message' => $sanitizedMessage,
                'file_path' => isset($context['file']) ? ErrorSanitizer::relativePath((string) $context['file']) : null,
                'file_line' => isset($context['line']) && is_numeric($context['line']) ? (int) $context['line'] : null,
                'stack_trace' => null,
                'request' => $request,
                'extra_context' => $context,
            ]);
        });
    }

    /**
     * @param  callable(): ?SystemErrorLog  $callback
     */
    private function runGuarded(callable $callback): ?SystemErrorLog
    {
        self::$recording = true;
        try {
            if (! $this->tablesReady()) {
                return null;
            }

            return $callback();
        } catch (\Throwable $fallback) {
            $this->writeFallbackLog($fallback);

            return null;
        } finally {
            self::$recording = false;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function persist(array $payload): ?SystemErrorLog
    {
        $severity = ErrorSeverity::query()->where('code', $payload['severity_code'])->first()
            ?? ErrorSeverity::query()->where('code', ErrorSeverity::CODE_ERROR)->first();
        $openStatus = ErrorStatus::query()->where('code', ErrorStatus::CODE_OPEN)->first();

        if (! $severity || ! $openStatus) {
            return null;
        }

        /** @var Request|null $request */
        $request = $payload['request'] ?? null;
        $user = $this->currentUser();
        $ip = $request ? $request->ip() : null;
        $ipHash = ErrorSanitizer::hashIp($ip);
        $requestUrl = $request ? ErrorSanitizer::sanitizeUrl($request->fullUrl()) : null;
        $requestMethod = $request ? Str::upper(Str::limit($request->method(), 16, '')) : (app()->runningInConsole() ? 'CLI' : null);
        $routeName = $request?->route()?->getName();
        $userAgent = $request ? Str::limit(ErrorSanitizer::sanitizeString((string) $request->userAgent(), 512), 512, '…') : null;

        $contextData = [];
        if ($request) {
            $requestContext = ErrorSanitizer::sanitizeRequest($request);
            if ($requestContext !== []) {
                $contextData['request'] = $requestContext;
            }
        }
        if (app()->runningInConsole() && isset($_SERVER['argv']) && is_array($_SERVER['argv'])) {
            $contextData['command'] = ErrorSanitizer::sanitizeString(implode(' ', array_slice($_SERVER['argv'], 0, 12)), 500);
        }
        $extra = is_array($payload['extra_context'] ?? null) ? ErrorSanitizer::sanitizeArray($payload['extra_context']) : [];
        if ($extra !== []) {
            $contextData['extra'] = $extra;
        }

        $fingerprint = ErrorFingerprint::compute(
            identifier: (string) $payload['identifier'],
            filePath: $payload['file_path'],
            fileLine: $payload['file_line'],
            source: (string) $payload['source'],
            message: (string) $payload['message'],
            httpStatus: $payload['http_status'],
        );

        $diagnosed = $this->advisor->diagnose([
            'exception_class' => $payload['exception_class'],
            'error_code' => $payload['error_code'],
            'http_status' => $payload['http_status'],
            'message' => $payload['message'],
            'file_path' => $payload['file_path'],
            'file_line' => $payload['file_line'],
            'source' => $payload['source'],
            'category' => $payload['category'],
        ]);

        $now = now('UTC');
        $existing = SystemErrorLog::query()
            ->withoutTrashed()
            ->with(['status', 'severity'])
            ->where('fingerprint', $fingerprint)
            ->first();

        $isRegression = false;

        if ($existing) {
            $updates = [
                'occurrence_count' => $existing->occurrence_count + 1,
                'last_occurred_at' => $now,
                'message' => $payload['message'],
                'title' => $payload['title'],
                'stack_trace' => $payload['stack_trace'] ?? $existing->stack_trace,
                'request_method' => $requestMethod ?? $existing->request_method,
                'request_url' => $requestUrl ?? $existing->request_url,
                'route_name' => $routeName ?? $existing->route_name,
                'user_id' => $user?->id ?? $existing->user_id,
                'user_name_snapshot' => $user ? $user->name : $existing->user_name_snapshot,
                'ip_address' => filled($ip) ? $ip : $existing->ip_address,
                'ip_hash' => $ipHash ?? $existing->ip_hash,
                'user_agent' => filled($userAgent) ? $userAgent : $existing->user_agent,
                'context' => $contextData !== [] ? $contextData : $existing->context,
                'suggestion_rule' => $diagnosed['rule'],
                'suggestion_confidence' => $diagnosed['confidence'],
                'suggestion_params' => $diagnosed['params'],
            ];

            // Escalate severity if a worse severity hits the same fingerprint.
            if ($severity->weight > $existing->severity_weight) {
                $updates['error_severity_id'] = $severity->id;
                $updates['severity_weight'] = $severity->weight;
            }

            // Auto-reopen on regression when a previously resolved error recurs (K3).
            if ($existing->status?->code === ErrorStatus::CODE_RESOLVED) {
                $isRegression = true;
                $previousStatusId = $existing->error_status_id;
                $updates['error_status_id'] = $openStatus->id;
                $updates['is_regressed'] = true;
                $updates['reopened_count'] = $existing->reopened_count + 1;
                $updates['reopened_at'] = $now;
                $updates['resolved_at'] = null;
                $updates['resolved_by'] = null;

                $existing->forceFill($updates)->saveQuietly();
                $existing->setRelation('status', $openStatus);

                activity('gavreka')
                    ->performedOn($existing)
                    ->event('error_reopened_on_recurrence')
                    ->withProperties([
                        'old' => ['error_status_id' => $previousStatusId, 'is_regressed' => false],
                        'attributes' => ['error_status_id' => $openStatus->id, 'is_regressed' => true, 'reopened_count' => $existing->reopened_count],
                        'changed_fields' => ['error_status_id', 'is_regressed', 'reopened_count', 'reopened_at'],
                        'actor_name' => 'System',
                    ])
                    ->log('SystemErrorLog: error_reopened_on_recurrence');
            } else {
                $existing->forceFill($updates)->saveQuietly();
            }

            $log = $existing;
        } else {
            $log = new SystemErrorLog;
            $log->forceFill([
                'reference_code' => SystemErrorLog::generateReferenceCode(),
                'fingerprint' => $fingerprint,
                'error_severity_id' => $severity->id,
                'error_status_id' => $openStatus->id,
                'severity_weight' => $severity->weight,
                'source' => $payload['source'],
                'category' => $payload['category'],
                'exception_class' => $payload['exception_class'],
                'error_code' => $payload['error_code'],
                'http_status' => $payload['http_status'],
                'title' => $payload['title'],
                'message' => $payload['message'],
                'file_path' => $payload['file_path'],
                'file_line' => $payload['file_line'],
                'stack_trace' => $payload['stack_trace'],
                'request_method' => $requestMethod,
                'request_url' => $requestUrl,
                'route_name' => $routeName,
                'user_id' => $user?->id,
                'user_name_snapshot' => $user?->name,
                'ip_address' => filled($ip) ? $ip : null,
                'ip_hash' => $ipHash,
                'user_agent' => filled($userAgent) ? $userAgent : null,
                'context' => $contextData !== [] ? $contextData : null,
                'environment' => (string) app()->environment(),
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'suggestion_rule' => $diagnosed['rule'],
                'suggestion_confidence' => $diagnosed['confidence'],
                'suggestion_params' => $diagnosed['params'],
                'occurrence_count' => 1,
                'first_occurred_at' => $now,
                'last_occurred_at' => $now,
                'is_regressed' => false,
                'reopened_count' => 0,
            ]);
            // Automatic capture uses saveQuietly so activity_log stays focused on human/workflow mutations.
            $log->saveQuietly();
            $log->setRelation('severity', $severity);
            $log->setRelation('status', $openStatus);
        }

        $this->recordOccurrence($log, [
            'occurred_at' => $now,
            'http_status' => $payload['http_status'],
            'request_method' => $requestMethod,
            'request_url' => $requestUrl,
            'route_name' => $routeName,
            'user_id' => $user?->id,
            'user_name_snapshot' => $user?->name,
            'ip_address' => filled($ip) ? $ip : null,
            'user_agent' => filled($userAgent) ? $userAgent : null,
            'message_excerpt' => Str::limit((string) $payload['message'], 500, '…'),
            'context' => $contextData !== [] ? $contextData : null,
        ]);

        if (! $log->isIgnored()) {
            $this->notifier->notifyIfEligible($log, $isRegression);
        }

        return $log;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function recordOccurrence(SystemErrorLog $log, array $attributes): void
    {
        $recentCount = SystemErrorOccurrence::query()
            ->where('system_error_log_id', $log->id)
            ->where('occurred_at', '>=', now('UTC')->subMinute())
            ->count();

        if ($recentCount >= self::MAX_OCCURRENCES_PER_MINUTE) {
            return;
        }

        SystemErrorOccurrence::create(array_merge(
            ['system_error_log_id' => $log->id],
            $attributes,
        ));

        // Trim oldest occurrence rows beyond the retention cap per error log.
        $excess = SystemErrorOccurrence::query()
            ->where('system_error_log_id', $log->id)
            ->orderByDesc('occurred_at')
            ->skip(self::MAX_OCCURRENCES_PER_LOG)
            ->take(25)
            ->pluck('id');

        if ($excess->isNotEmpty()) {
            SystemErrorOccurrence::query()->whereIn('id', $excess)->delete();
        }
    }

    private function tablesReady(): bool
    {
        try {
            return Schema::hasTable('system_error_logs')
                && Schema::hasTable('error_severities')
                && Schema::hasTable('error_statuses');
        } catch (\Throwable) {
            return false;
        }
    }

    private function currentRequest(): ?Request
    {
        if (! app()->bound('request')) {
            return null;
        }

        $request = app('request');

        return $request instanceof Request && ! app()->runningInConsole() ? $request : null;
    }

    private function currentUser(): ?User
    {
        try {
            $user = Auth::user();

            return $user instanceof User ? $user : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private static function wasAlreadyCaptured(\Throwable $e): bool
    {
        return self::$capturedThrowables !== null && isset(self::$capturedThrowables[$e]);
    }

    private static function markCaptured(\Throwable $e): void
    {
        self::$capturedThrowables ??= new \WeakMap;
        self::$capturedThrowables[$e] = true;
    }

    private function writeFallbackLog(\Throwable $fallback): void
    {
        try {
            Log::channel('operations')->warning('System error recorder fallback triggered', [
                '_error_tracker_internal' => true,
                'error' => class_basename($fallback),
            ]);
        } catch (\Throwable) {
            // Silently swallow to guarantee zero cascading failure.
        }
    }
}
