<?php

namespace App\Services;

use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;

/**
 * Applies runtime SMTP and sender configuration stored in SiteSettings across HTTP,
 * Livewire, and CLI/scheduler contexts, purging any cached SMTP mailer instance when
 * settings change (without interfering with Mail::fake() in tests).
 */
class MailRuntimeConfig
{
    public const ALLOWED_SMTP_PORTS = [25, 465, 587, 2525];

    private static ?string $lastSignature = null;

    private static bool $applying = false;

    private static bool $customOverride = false;

    public static function setCustomOverride(bool $active): void
    {
        self::$customOverride = $active;
    }

    public static function isCustomOverride(): bool
    {
        return self::$customOverride;
    }

    public static function apply(?SiteSettings $settings = null): bool
    {
        if (self::$applying) {
            return false;
        }

        self::$applying = true;
        self::$customOverride = false;

        try {
            return self::applyInternal($settings);
        } finally {
            self::$applying = false;
        }
    }

    private static function applyInternal(?SiteSettings $settings = null): bool
    {
        $settings ??= app(SiteSettings::class);

        $fromName = trim((string) ($settings->get('mail_from_name') ?? ''));
        $fromAddress = trim((string) ($settings->get('mail_from_address') ?? ''));
        if ($fromName !== '') {
            Config::set('mail.from.name', $fromName);
        }
        if ($fromAddress !== '') {
            Config::set('mail.from.address', $fromAddress);
        }

        $host = self::sanitizeHost((string) ($settings->get('smtp_host') ?? ''));
        if ($host === '') {
            return false;
        }

        $rawPort = $settings->get('smtp_port');
        $port = is_numeric($rawPort) && (int) $rawPort > 0 ? (int) $rawPort : null;

        if (! self::isValidSmtpEndpoint($host, $port)) {
            return false;
        }

        $scheme = strtolower(trim((string) ($settings->get('smtp_scheme') ?? '')));
        if (! in_array($scheme, ['smtp', 'smtps'], true)) {
            $scheme = $port === 465 ? 'smtps' : 'smtp';
        }

        $username = $settings->get('smtp_username');
        $username = is_string($username) ? trim($username) : $username;
        $username = filled($username) ? $username : null;

        $password = $settings->get('smtp_password');
        $password = is_string($password) && $password !== '' ? $password : null;

        $timeout = config('mail.mailers.smtp.timeout');
        $effectiveTimeout = is_numeric($timeout) && (int) $timeout > 0 ? (int) $timeout : 15;

        Config::set('mail.default', 'smtp');
        Config::set('mail.mailers.smtp.host', $host);
        Config::set('mail.mailers.smtp.port', $port);
        Config::set('mail.mailers.smtp.username', $username);
        Config::set('mail.mailers.smtp.password', $password);
        Config::set('mail.mailers.smtp.scheme', $scheme);
        Config::set('mail.mailers.smtp.timeout', $effectiveTimeout);

        $signature = hash('sha256', json_encode([
            $fromName,
            $fromAddress,
            $host,
            $port,
            $username,
            $password !== null ? hash('sha256', $password) : null,
            $scheme,
            $effectiveTimeout,
        ], JSON_THROW_ON_ERROR));

        if (self::$lastSignature !== $signature) {
            if (app()->resolved('mail.manager')) {
                $mailerRoot = Mail::getFacadeRoot();
                if ($mailerRoot instanceof MailManager) {
                    $mailerRoot->purge('smtp');
                }
            }
            self::$lastSignature = $signature;
        }

        return true;
    }

    /**
     * Clears runtime SMTP credentials/host and purges any cached SMTP mailer instance.
     */
    public static function clearSmtpTransport(): void
    {
        Config::set('mail.mailers.smtp.host', null);
        Config::set('mail.mailers.smtp.port', null);
        Config::set('mail.mailers.smtp.username', null);
        Config::set('mail.mailers.smtp.password', null);
        if (app()->resolved('mail.manager')) {
            $mailerRoot = Mail::getFacadeRoot();
            if ($mailerRoot instanceof MailManager) {
                $mailerRoot->purge('smtp');
            }
        }
        self::$lastSignature = null;
        self::$customOverride = false;
    }

    /**
     * Maps SMTP transport exceptions to safe, secret-free bilingual guidance messages.
     */
    public static function diagnoseFailure(\Throwable $e): string
    {
        $message = strtolower($e->getMessage());

        if (
            str_contains($message, 'getaddrinfo')
            || str_contains($message, 'nodename nor servname')
            || str_contains($message, 'name or service not known')
            || str_contains($message, 'temporary failure in name resolution')
        ) {
            return __('fields.test_email_hint_dns');
        }

        if (
            str_contains($message, 'failed to authenticate')
            || str_contains($message, '535')
            || str_contains($message, '534')
            || str_contains($message, 'username and password not accepted')
            || str_contains($message, 'authentication')
        ) {
            return __('fields.test_email_hint_auth');
        }

        if (
            str_contains($message, 'ssl')
            || str_contains($message, 'tls')
            || str_contains($message, 'starttls')
            || str_contains($message, 'wrong version number')
            || str_contains($message, 'handshake')
            || str_contains($message, 'crypto')
        ) {
            return __('fields.test_email_hint_tls');
        }

        if (
            str_contains($message, 'timed out')
            || str_contains($message, 'connection refused')
            || str_contains($message, 'network is unreachable')
            || str_contains($message, 'unable to connect')
        ) {
            return __('fields.test_email_hint_connection');
        }

        return __('fields.test_email_hint_generic');
    }

    public static function sanitizeHost(string $raw): string
    {
        $host = trim($raw);
        if ($host === '') {
            return '';
        }
        $host = preg_replace('#^smtps?://#i', '', $host) ?? $host;

        return strtolower(trim($host, " \t\n\r\0\x0B/[]"));
    }

    /**
     * Validates an SMTP host and port against internal SSRF and non-SMTP port probing.
     * Standard submission ports (25, 465, 587, 2525) and public routable hosts are allowed;
     * internal relays must be explicitly listed in `config('gavreka.mail_allowed_hosts')`.
     */
    public static function isValidSmtpEndpoint(?string $rawHost, mixed $rawPort = null): bool
    {
        $host = self::sanitizeHost((string) $rawHost);
        if ($host === '') {
            return false;
        }

        // Reject embedded credentials, ports, paths, or whitespace inside host field.
        if (preg_match('/[\s\/:@\?\#\\\\]/', $host) === 1) {
            return false;
        }

        $allowedHosts = (array) config('gavreka.mail_allowed_hosts', []);
        $explicitlyAllowed = in_array($host, $allowedHosts, true);

        if ($rawPort !== null && $rawPort !== '') {
            if (! is_numeric($rawPort)) {
                return false;
            }
            $port = (int) $rawPort;
            if ($port < 1 || $port > 65535) {
                return false;
            }
            if (! $explicitlyAllowed && ! in_array($port, self::ALLOWED_SMTP_PORTS, true)) {
                return false;
            }
        }

        if ($explicitlyAllowed) {
            return true;
        }

        if (
            $host === 'localhost'
            || $host === 'metadata'
            || $host === 'metadata.google.internal'
            || str_ends_with($host, '.localhost')
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.internal')
            || str_ends_with($host, '.home.arpa')
        ) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        if (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            return false;
        }

        $ipv4s = @gethostbynamel($host);
        if (is_array($ipv4s)) {
            foreach ($ipv4s as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    return false;
                }
            }
        }

        $aaaaRecords = @dns_get_record($host, DNS_AAAA);
        if (is_array($aaaaRecords)) {
            foreach ($aaaaRecords as $record) {
                $ipv6 = (string) ($record['ipv6'] ?? '');
                if ($ipv6 !== '' && filter_var($ipv6, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    return false;
                }
            }
        }

        return true;
    }

    public static function resetMemo(): void
    {
        self::$lastSignature = null;
        self::$customOverride = false;
    }
}
