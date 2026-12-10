<?php

namespace App\Services;

use App\Models\MailSenderAccount;
use App\Models\User;
use App\Support\Seo;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves outbound email sender identity and SMTP transport configuration.
 * Supports:
 * - `account:<uuid>`: a configured MailSenderAccount (custom encrypted SMTP or global SMTP).
 * - `user:<uuid>`: a specific internal User (uses that user's MailSenderAccount if one exists,
 *   otherwise sends via global SMTP using the user's name and Reply-To address).
 * - null / '' / 'default': purpose-matched MailSenderAccount -> default MailSenderAccount -> SiteSettings SMTP.
 */
class MailSenderResolver
{
    private static ?string $lastCustomSignature = null;

    public static function resetMemo(): void
    {
        self::$lastCustomSignature = null;
        MailRuntimeConfig::resetMemo();
    }

    /**
     * Restores global SiteSettings SMTP/From configuration (or clears custom SMTP transport
     * when global SMTP is unconfigured) so persistent queue workers never leak per-account
     * credentials or From identities into subsequent jobs.
     */
    public static function restoreGlobal(): void
    {
        $hadCustom = self::$lastCustomSignature !== null || MailRuntimeConfig::isCustomOverride();
        self::$lastCustomSignature = null;
        MailRuntimeConfig::setCustomOverride(false);
        if ($hadCustom) {
            MailRuntimeConfig::resetMemo();
        }
        $settings = app(SiteSettings::class);
        if (! MailRuntimeConfig::apply($settings)) {
            if ($hadCustom) {
                MailRuntimeConfig::clearSmtpTransport();
            }
        }
    }

    public static function keyForAccount(MailSenderAccount $account): string
    {
        return 'account:'.$account->id;
    }

    public static function keyForUser(User $user): string
    {
        return 'user:'.$user->id;
    }

    public static function settingKeyForPurpose(string $purpose): string
    {
        return 'mail_sender_'.$purpose;
    }

    /**
     * Configured sender key in SiteSettings for a specific email purpose (`account:<uuid>` or `user:<uuid>`).
     */
    public function configuredKeyForPurpose(?string $purpose): ?string
    {
        if (! is_string($purpose) || ! in_array($purpose, MailSenderAccount::PURPOSES, true)) {
            return null;
        }

        $value = app(SiteSettings::class)->get(self::settingKeyForPurpose($purpose));
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' && $trimmed !== 'default' ? $trimmed : null;
    }

    /**
     * Whether SiteSettings locks outbound emails of this purpose to its configured sender account/user.
     */
    public function isLockedFor(?string $purpose): bool
    {
        return (bool) app(SiteSettings::class)->get('mail_sender_strict', false)
            && $this->configuredKeyForPurpose($purpose) !== null;
    }

    /**
     * Check whether outbound SMTP delivery is available for the given sender/purpose.
     */
    public function isAvailable(?string $senderKey = null, ?string $purpose = null): bool
    {
        $resolved = $this->resolve($senderKey, $purpose);

        return $resolved['smtp_available'];
    }

    /**
     * Resolve sender identity and effective SMTP source without mutating mail config.
     * Never returns SMTP passwords.
     *
     * @return array{
     *     mode: string,
     *     sender_key: ?string,
     *     account_id: ?string,
     *     user_id: ?string,
     *     user_name: ?string,
     *     label: string,
     *     from_name: string,
     *     from_address: string,
     *     reply_to: ?string,
     *     smtp_source: string,
     *     smtp_host: ?string,
     *     smtp_port: ?int,
     *     smtp_scheme: string,
     *     smtp_available: bool,
     *     account: ?MailSenderAccount
     * }
     */
    public function resolve(?string $senderKey = null, ?string $purpose = null): array
    {
        $settings = app(SiteSettings::class);
        $siteName = Seo::siteName();
        $globalFromName = trim((string) ($settings->get('mail_from_name') ?: config('mail.from.name', $siteName)));
        $globalFromAddress = trim((string) ($settings->get('mail_from_address') ?: config('mail.from.address', '')));
        $globalHost = $this->cleanHost((string) ($settings->get('smtp_host') ?? ''));
        $globalPort = $this->normalizePort($settings->get('smtp_port'));
        if ($globalHost !== '' && ! MailRuntimeConfig::isValidSmtpEndpoint($globalHost, $globalPort)) {
            $globalHost = '';
        }
        $globalScheme = $this->normalizeScheme($settings->get('smtp_scheme'), $globalPort);
        $globalContact = trim((string) ($settings->get('contact_email') ?? ''));

        $account = null;
        $selectedUser = null;
        $mappedKey = $this->configuredKeyForPurpose($purpose);
        $strictRouting = (bool) $settings->get('mail_sender_strict', false);

        if ($strictRouting && $mappedKey !== null) {
            $trimmedKey = $mappedKey;
        } else {
            $trimmedKey = trim((string) $senderKey);
            if (($trimmedKey === '' || $trimmedKey === 'default') && $mappedKey !== null) {
                $trimmedKey = $mappedKey;
            }
        }

        if (str_starts_with($trimmedKey, 'account:') && $this->tableReady()) {
            $accountId = substr($trimmedKey, strlen('account:'));
            $account = MailSenderAccount::query()
                ->with('user')
                ->where('is_active', true)
                ->whereKey($accountId)
                ->first();
        } elseif (str_starts_with($trimmedKey, 'user:')) {
            $userId = substr($trimmedKey, strlen('user:'));
            $selectedUser = User::query()
                ->where('is_active', true)
                ->whereKey($userId)
                ->first();

            if ($selectedUser && $this->tableReady()) {
                $account = MailSenderAccount::query()
                    ->with('user')
                    ->where('is_active', true)
                    ->where('user_id', $selectedUser->id)
                    ->orderByDesc('is_default')
                    ->orderBy('sort_order')
                    ->first();
            }
        }

        if ($account === null && $selectedUser === null && $this->tableReady()) {
            if (filled($purpose)) {
                $account = MailSenderAccount::query()
                    ->with('user')
                    ->where('is_active', true)
                    ->orderByDesc('is_default')
                    ->orderBy('sort_order')
                    ->get()
                    ->first(fn (MailSenderAccount $a): bool => is_array($a->purposes) && in_array($purpose, $a->purposes, true));
            }

            if (! $account) {
                $account = MailSenderAccount::query()
                    ->with('user')
                    ->where('is_active', true)
                    ->where('is_default', true)
                    ->orderBy('sort_order')
                    ->first();
            }
        }

        if ($account instanceof MailSenderAccount) {
            $useCustom = $account->hasValidCustomSmtp();
            $host = $useCustom ? $this->cleanHost((string) $account->smtp_host) : $globalHost;
            $port = $useCustom ? $this->normalizePort($account->smtp_port) : $globalPort;
            $scheme = $useCustom ? $this->normalizeScheme($account->smtp_scheme, $port) : $globalScheme;

            return [
                'mode' => 'account',
                'sender_key' => self::keyForAccount($account),
                'account_id' => $account->id,
                'user_id' => $account->user_id,
                'user_name' => $account->user?->name,
                'label' => $account->name.($account->user ? ' ('.$account->user->name.')' : ''),
                'from_name' => trim($account->from_name) !== '' ? trim($account->from_name) : $globalFromName,
                'from_address' => trim($account->from_address) !== '' ? trim($account->from_address) : $globalFromAddress,
                'reply_to' => filled($account->reply_to_address) ? trim((string) $account->reply_to_address) : ($account->user?->email ?: ($globalContact !== '' ? $globalContact : null)),
                'smtp_source' => $useCustom ? 'custom' : 'global',
                'smtp_host' => $host !== '' ? $host : null,
                'smtp_port' => $port,
                'smtp_scheme' => $scheme,
                'smtp_available' => $host !== '',
                'account' => $account,
            ];
        }

        if ($selectedUser instanceof User) {
            $fromName = $selectedUser->name.' — '.$siteName;
            $fromAddress = $globalFromAddress !== '' ? $globalFromAddress : (string) $selectedUser->email;

            return [
                'mode' => 'user',
                'sender_key' => self::keyForUser($selectedUser),
                'account_id' => null,
                'user_id' => $selectedUser->id,
                'user_name' => $selectedUser->name,
                'label' => $selectedUser->name.' <'.$selectedUser->email.'>',
                'from_name' => $fromName,
                'from_address' => $fromAddress,
                'reply_to' => filled($selectedUser->email) ? (string) $selectedUser->email : ($globalContact !== '' ? $globalContact : null),
                'smtp_source' => 'global',
                'smtp_host' => $globalHost !== '' ? $globalHost : null,
                'smtp_port' => $globalPort,
                'smtp_scheme' => $globalScheme,
                'smtp_available' => $globalHost !== '',
                'account' => null,
            ];
        }

        return [
            'mode' => 'global',
            'sender_key' => null,
            'account_id' => null,
            'user_id' => null,
            'user_name' => null,
            'label' => $globalFromName.($globalFromAddress !== '' ? ' <'.$globalFromAddress.'>' : ''),
            'from_name' => $globalFromName,
            'from_address' => $globalFromAddress,
            'reply_to' => $globalContact !== '' ? $globalContact : null,
            'smtp_source' => 'global',
            'smtp_host' => $globalHost !== '' ? $globalHost : null,
            'smtp_port' => $globalPort,
            'smtp_scheme' => $globalScheme,
            'smtp_available' => $globalHost !== '',
            'account' => null,
        ];
    }

    /**
     * Resolve and apply runtime SMTP + From config for the chosen sender.
     * Returns resolved metadata array on success, or null if no SMTP host is available.
     *
     * @return array<string, mixed>|null
     */
    public function apply(?string $senderKey = null, ?string $purpose = null): ?array
    {
        $resolved = $this->resolve($senderKey, $purpose);
        if (! $resolved['smtp_available']) {
            return null;
        }

        $settings = app(SiteSettings::class);
        $account = $resolved['account'];

        if ($account instanceof MailSenderAccount && $account->hasValidCustomSmtp()) {
            $host = (string) $resolved['smtp_host'];
            $port = $resolved['smtp_port'];
            $scheme = (string) $resolved['smtp_scheme'];
            $username = is_string($account->smtp_username) && trim($account->smtp_username) !== '' ? trim($account->smtp_username) : null;
            $password = is_string($account->smtp_password) && $account->smtp_password !== '' ? $account->smtp_password : null;
            $timeout = config('mail.mailers.smtp.timeout');
            $effectiveTimeout = is_numeric($timeout) && (int) $timeout > 0 ? (int) $timeout : 15;

            Config::set('mail.default', 'smtp');
            Config::set('mail.from.name', $resolved['from_name']);
            if ($resolved['from_address'] !== '') {
                Config::set('mail.from.address', $resolved['from_address']);
            }
            Config::set('mail.mailers.smtp.host', $host);
            Config::set('mail.mailers.smtp.port', $port);
            Config::set('mail.mailers.smtp.username', $username);
            Config::set('mail.mailers.smtp.password', $password);
            Config::set('mail.mailers.smtp.scheme', $scheme);
            Config::set('mail.mailers.smtp.timeout', $effectiveTimeout);

            $signature = hash('sha256', json_encode([
                'custom',
                $account->id,
                $resolved['from_name'],
                $resolved['from_address'],
                $host,
                $port,
                $username,
                $password !== null ? hash('sha256', $password) : null,
                $scheme,
                $effectiveTimeout,
            ], JSON_THROW_ON_ERROR));

            if (self::$lastCustomSignature !== $signature) {
                if (app()->resolved('mail.manager')) {
                    $mailerRoot = Mail::getFacadeRoot();
                    if ($mailerRoot instanceof MailManager) {
                        $mailerRoot->purge('smtp');
                    }
                }
                self::$lastCustomSignature = $signature;
                MailRuntimeConfig::resetMemo();
            }

            MailRuntimeConfig::setCustomOverride(true);

            return $resolved;
        }

        // Global SMTP from SiteSettings, with optional sender From Name / Address override.
        MailRuntimeConfig::setCustomOverride(false);
        if (! MailRuntimeConfig::apply($settings)) {
            return null;
        }

        $overrideFrom = false;
        if ($resolved['from_name'] !== '' && $resolved['from_name'] !== config('mail.from.name')) {
            Config::set('mail.from.name', $resolved['from_name']);
            $overrideFrom = true;
        }
        if ($resolved['from_address'] !== '' && $resolved['from_address'] !== config('mail.from.address')) {
            Config::set('mail.from.address', $resolved['from_address']);
            $overrideFrom = true;
        }

        if ($overrideFrom) {
            $overrideSig = hash('sha256', json_encode(['global-override', $resolved['from_name'], $resolved['from_address']], JSON_THROW_ON_ERROR));
            if (self::$lastCustomSignature !== $overrideSig) {
                if (app()->resolved('mail.manager')) {
                    $mailerRoot = Mail::getFacadeRoot();
                    if ($mailerRoot instanceof MailManager) {
                        $mailerRoot->purge('smtp');
                    }
                }
                self::$lastCustomSignature = $overrideSig;
                MailRuntimeConfig::resetMemo();
            }
            MailRuntimeConfig::setCustomOverride(true);
        } else {
            self::$lastCustomSignature = null;
            MailRuntimeConfig::setCustomOverride(false);
        }

        return $resolved;
    }

    /**
     * Build select options for Filament modals:
     * 1) Default system sender
     * 2) Active MailSenderAccounts (with linked User & SMTP mode badge text)
     * 3) Active internal Users (send on behalf of User via global SMTP + Reply-To)
     *
     * @return array<string, string>
     */
    public function selectOptions(?string $purpose = null): array
    {
        $default = $this->resolve(null, $purpose);

        return array_merge(
            ['default' => __('mail_senders.default_option', ['label' => $default['label']])],
            $this->selectableEntries(),
        );
    }

    /**
     * Build select options for SiteSettings per-purpose routing rules.
     *
     * @return array<string, string>
     */
    public function routingOptions(): array
    {
        return array_merge(
            ['default' => __('mail_senders.routing_auto_option')],
            $this->selectableEntries(),
        );
    }

    /**
     * @return array<string, string>
     */
    private function selectableEntries(): array
    {
        $options = [];
        $accountUserIds = [];
        if ($this->tableReady()) {
            $accounts = MailSenderAccount::query()
                ->with('user')
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get();

            foreach ($accounts as $acc) {
                $options[self::keyForAccount($acc)] = $acc->displayLabel();
                if ($acc->user_id !== null) {
                    $accountUserIds[] = $acc->user_id;
                }
            }
        }

        $staffUsers = User::query()
            ->where('is_active', true)
            ->whereNotNull('email')
            ->where(function ($q): void {
                $q->whereHas('roles.permissions', fn ($p) => $p->where('name', 'dashboard.access'))
                    ->orWhereHas('permissions', fn ($p) => $p->where('name', 'dashboard.access'));
            })
            ->orderBy('name')
            ->get();

        foreach ($staffUsers as $staff) {
            if (in_array($staff->id, $accountUserIds, true)) {
                continue;
            }
            $options[self::keyForUser($staff)] = __('mail_senders.user_option', [
                'name' => $staff->name,
                'email' => $staff->email,
            ]);
        }

        return $options;
    }

    private function tableReady(): bool
    {
        try {
            return Schema::hasTable('mail_sender_accounts');
        } catch (\Throwable) {
            return false;
        }
    }

    private function cleanHost(string $raw): string
    {
        $host = trim($raw);
        if ($host === '') {
            return '';
        }
        $host = preg_replace('#^smtps?://#i', '', $host) ?? $host;

        return trim($host, " \t\n\r\0\x0B/");
    }

    private function normalizePort(mixed $raw): ?int
    {
        return is_numeric($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    private function normalizeScheme(mixed $raw, ?int $port): string
    {
        $scheme = strtolower(trim((string) ($raw ?? '')));
        if (in_array($scheme, ['smtp', 'smtps'], true)) {
            return $scheme;
        }

        return $port === 465 ? 'smtps' : 'smtp';
    }
}
