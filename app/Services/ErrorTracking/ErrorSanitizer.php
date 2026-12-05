<?php

namespace App\Services\ErrorTracking;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Redacts secrets, credentials, tokens, cookies, and absolute host paths before anything
 * reaches system_error_logs or system_error_occurrences.
 */
final class ErrorSanitizer
{
    public const REDACTED = '[REDACTED]';

    private const SECRET_KEY_PATTERN = '/password|passwd|pwd|token|secret|recovery|two_factor|server_key|client_key|api_key|private_key|extra_config|authorization|cookie|set-cookie|csrf|xsrf|passphrase|otp|pin|credit_card|card_number|cvv|cvc|signature|turnstile|app_key|bearer/i';

    private const SAFE_HEADERS = [
        'accept',
        'accept-language',
        'content-type',
        'content-length',
        'host',
        'origin',
        'referer',
        'user-agent',
        'x-forwarded-proto',
        'x-livewire',
        'x-requested-with',
    ];

    private const MAX_DEPTH = 5;

    private const MAX_KEYS = 40;

    private const MAX_TRACE_FRAMES = 35;

    public static function hashIp(?string $ip): ?string
    {
        $trimmed = trim((string) $ip);
        if ($trimmed === '') {
            return null;
        }

        return hash_hmac('sha256', $trimmed, (string) config('app.key', 'gavreka'));
    }

    public static function isSecretKey(string $key): bool
    {
        return (bool) preg_match(self::SECRET_KEY_PATTERN, $key);
    }

    public static function relativePath(?string $path): ?string
    {
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $normalized = str_replace('\\', '/', $path);
        $base = rtrim(str_replace('\\', '/', base_path()), '/');
        if ($base !== '' && str_starts_with($normalized, $base.'/')) {
            return substr($normalized, strlen($base) + 1);
        }

        return $normalized;
    }

    public static function sanitizeString(?string $value, int $maxLength = 4000): string
    {
        if (! is_string($value) || $value === '') {
            return '';
        }

        $clean = $value;

        // Redact Bearer / Basic authorization tokens.
        $clean = preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9\-._~+\/]+=*/i', '$1 '.self::REDACTED, $clean) ?? $clean;

        // Redact credentials embedded in connection DSNs (e.g., mysql://user:pass@host).
        $clean = preg_replace('#([a-z][a-z0-9+.\-]*://)([^/\s:@]+):([^/\s@]+)@#i', '$1'.self::REDACTED.':'.self::REDACTED.'@', $clean) ?? $clean;

        // Redact inline key=value or JSON-like secret assignments.
        $clean = preg_replace(
            '/(["\']?(?:password|passwd|pwd|token|secret|api_key|server_key|client_key|webhook_secret|private_key|turnstile_secret_key|smtp_password|whatsapp_token|recovery_code|authorization|app_key)["\']?\s*[:=]\s*)(["\']?)([^\s"\',;&}\]]+)\2/i',
            '$1$2'.self::REDACTED.'$2',
            $clean
        ) ?? $clean;

        // Redact sensitive query string parameters embedded inside strings.
        $clean = preg_replace(
            '/([?&](?:token|secret|password|key|api_key|signature|auth|otp|recovery_code)=)([^&\s#]+)/i',
            '$1'.self::REDACTED,
            $clean
        ) ?? $clean;

        // Normalize absolute base_path occurrences into project-relative paths.
        $base = rtrim(str_replace('\\', '/', base_path()), '/');
        if ($base !== '') {
            $clean = str_replace([$base.'/', str_replace('/', '\\', $base).'\\'], '', $clean);
        }

        return Str::limit($clean, $maxLength, '…');
    }

    public static function sanitizeUrl(?string $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            return self::sanitizeString($url, 1500);
        }

        $rebuilt = '';
        if (isset($parts['scheme'])) {
            $rebuilt .= $parts['scheme'].'://';
        }
        if (isset($parts['host'])) {
            $rebuilt .= $parts['host'];
            if (isset($parts['port'])) {
                $rebuilt .= ':'.$parts['port'];
            }
        }
        $path = (string) ($parts['path'] ?? '');
        if ($path !== '') {
            $path = preg_replace('#(/(?:(?:client/)?invite|(?:admin/)?verify-email|password-reset/reset)/)[^/?\#]+#i', '$1[REDACTED]', $path) ?? $path;
        }
        $rebuilt .= $path;

        if (isset($parts['query']) && $parts['query'] !== '') {
            parse_str($parts['query'], $query);
            $sanitizedQuery = self::sanitizeArray($query);
            if ($sanitizedQuery !== []) {
                $rebuilt .= '?'.http_build_query($sanitizedQuery);
            }
        }

        return Str::limit($rebuilt, 1500, '…');
    }

    /**
     * @param  array<mixed, mixed>  $data
     * @return array<mixed, mixed>
     */
    public static function sanitizeArray(array $data, int $depth = 0): array
    {
        if ($depth >= self::MAX_DEPTH) {
            return ['[TRUNCATED]'];
        }

        $out = [];
        $count = 0;

        foreach ($data as $key => $value) {
            if ($count >= self::MAX_KEYS) {
                $out['__truncated'] = true;
                break;
            }
            $count++;

            $keyStr = (string) $key;
            if (self::isSecretKey($keyStr)) {
                $out[$key] = self::REDACTED;

                continue;
            }

            if ($value instanceof UploadedFile) {
                $out[$key] = [
                    'file' => Str::limit($value->getClientOriginalName(), 120),
                    'size' => $value->getSize(),
                    'mime' => $value->getClientMimeType(),
                ];

                continue;
            }

            if (is_array($value)) {
                $out[$key] = self::sanitizeArray($value, $depth + 1);

                continue;
            }

            if (is_string($value)) {
                $out[$key] = self::sanitizeString($value, 1000);

                continue;
            }

            if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
                $out[$key] = $value;

                continue;
            }

            if ($value instanceof \Throwable) {
                $out[$key] = [
                    'class' => $value::class,
                    'message' => self::sanitizeString($value->getMessage(), 500),
                ];

                continue;
            }

            if (is_object($value)) {
                $out[$key] = '['.$value::class.']';

                continue;
            }

            $out[$key] = '['.gettype($value).']';
        }

        return $out;
    }

    /**
     * Build sanitized stack frames without argument values so secrets passed to methods never leak.
     *
     * @return array<int, array{index: int, file: string, line: ?int, call: string, is_app: bool}>
     */
    public static function formatTrace(\Throwable $e): array
    {
        $frames = [];
        $rawFrames = array_slice($e->getTrace(), 0, self::MAX_TRACE_FRAMES);

        foreach ($rawFrames as $index => $frame) {
            $file = isset($frame['file']) ? (self::relativePath((string) $frame['file']) ?? '[internal]') : '[internal]';
            $line = isset($frame['line']) ? (int) $frame['line'] : null;
            $class = isset($frame['class']) ? (string) $frame['class'] : '';
            $type = isset($frame['type']) ? (string) $frame['type'] : '';
            $function = isset($frame['function']) ? (string) $frame['function'] : '';
            $call = trim($class.$type.$function);
            if ($call !== '') {
                $call .= '()';
            }

            $frames[] = [
                'index' => $index,
                'file' => Str::limit($file, 260, '…'),
                'line' => $line,
                'call' => Str::limit($call, 220, '…'),
                'is_app' => self::isApplicationPath($file),
            ];
        }

        return $frames;
    }

    public static function isApplicationPath(?string $relativePath): bool
    {
        if (! is_string($relativePath) || $relativePath === '' || $relativePath === '[internal]') {
            return false;
        }

        foreach (['app/', 'routes/', 'resources/', 'database/', 'config/', 'bootstrap/'] as $prefix) {
            if (str_starts_with($relativePath, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Extract sanitized request metadata (safe headers and redacted payload).
     *
     * @return array<string, mixed>
     */
    public static function sanitizeRequest(?Request $request): array
    {
        if (! $request) {
            return [];
        }

        $headers = [];
        foreach (self::SAFE_HEADERS as $header) {
            $val = $request->headers->get($header);
            if ($val !== null && $val !== '') {
                $headers[$header] = $header === 'referer'
                    ? (self::sanitizeUrl($val) ?? self::sanitizeString($val, 500))
                    : self::sanitizeString($val, 500);
            }
        }

        foreach (['authorization', 'cookie', 'x-csrf-token', 'x-xsrf-token', 'x-api-key'] as $sensitive) {
            if ($request->headers->has($sensitive)) {
                $headers[$sensitive] = self::REDACTED;
            }
        }

        $input = [];
        try {
            $all = $request->except(['_token']);
            if (is_array($all) && $all !== []) {
                $input = self::sanitizeArray($all);
            }
        } catch (\Throwable) {
            // Ignore unreadable request payload.
        }

        $data = [];
        if ($headers !== []) {
            $data['headers'] = $headers;
        }
        if ($input !== []) {
            $data['input'] = $input;
        }
        if ($request->is('livewire*') || $request->hasHeader('X-Livewire')) {
            $data['livewire'] = true;
        }

        return $data;
    }
}
