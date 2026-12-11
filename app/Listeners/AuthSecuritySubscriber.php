<?php

namespace App\Listeners;

use App\Models\User;
use App\Services\ActiveSessionManager;
use App\Services\Analytics\ClientDetails;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Records privacy-safe, secret-free authentication security events into activity_log
 * with cache-based anti-flooding against brute-force login attempts.
 */
class AuthSecuritySubscriber
{
    public function __construct(private ClientDetails $clientDetails) {}

    public function handleLogin(Login $event): void
    {
        if (! $event->user instanceof User || ! Schema::hasTable('activity_log')) {
            return;
        }

        $viaRemember = false;
        try {
            $viaRemember = (bool) auth($event->guard)->viaRemember();
        } catch (\Throwable) {
            $viaRemember = false;
        }

        if ($viaRemember && ! Cache::add('auth_sec:remember:'.$event->user->getKey(), 1, 900)) {
            return;
        }

        [$device, $maskedIp] = $this->requestContext();

        activity('gavreka')
            ->performedOn($event->user)
            ->causedBy($event->user)
            ->event('auth_login')
            ->withProperties([
                'actor_name' => $event->user->name,
                'locale' => $event->user->locale ?: app()->getLocale(),
                'attributes' => [
                    'guard' => (string) $event->guard,
                    'device' => $device,
                    'masked_ip' => $maskedIp,
                    'via_remember' => $viaRemember,
                ],
                'changed_fields' => ['device', 'masked_ip'],
            ])
            ->log('Authentication login succeeded');
    }

    public function handleLogout(Logout $event): void
    {
        if (! $event->user instanceof User || ! Schema::hasTable('activity_log')) {
            return;
        }

        [$device, $maskedIp] = $this->requestContext();

        activity('gavreka')
            ->performedOn($event->user)
            ->causedBy($event->user)
            ->event('auth_logout')
            ->withProperties([
                'actor_name' => $event->user->name,
                'locale' => $event->user->locale ?: app()->getLocale(),
                'attributes' => [
                    'guard' => (string) $event->guard,
                    'device' => $device,
                    'masked_ip' => $maskedIp,
                ],
                'changed_fields' => ['device', 'masked_ip'],
            ])
            ->log('Authentication logout');
    }

    public function handleFailed(Failed $event): void
    {
        // Only record against existing User records (prevents attackers from flooding activity_log with fake emails)
        // and throttle to at most 1 entry per 60 seconds per (user, IP) bucket.
        if (! $event->user instanceof User || ! Schema::hasTable('activity_log')) {
            return;
        }

        $rawIp = (string) (request()?->ip() ?? '');
        $throttleKey = 'auth_sec:failed:'.$event->user->getKey().':'.sha1($rawIp);
        if (! Cache::add($throttleKey, 1, 60)) {
            return;
        }

        [$device, $maskedIp] = $this->requestContext();

        activity('gavreka')
            ->performedOn($event->user)
            ->event('auth_failed')
            ->withProperties([
                'actor_name' => $event->user->name,
                'locale' => $event->user->locale ?: app()->getLocale(),
                'attributes' => [
                    'guard' => (string) $event->guard,
                    'device' => $device,
                    'masked_ip' => $maskedIp,
                ],
                'changed_fields' => ['device', 'masked_ip'],
            ])
            ->log('Failed login attempt');
    }

    public function handleLockout(Lockout $event): void
    {
        if (! Schema::hasTable('activity_log')) {
            return;
        }

        $rawIp = (string) ($event->request->ip() ?? '');
        if (! Cache::add('auth_sec:lockout:'.sha1($rawIp), 1, 300)) {
            return;
        }

        $email = strtolower(trim((string) $event->request->input('email', '')));
        $targetUser = $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)
            ? User::query()->whereRaw('LOWER(email) = ?', [$email])->first()
            : null;

        [$device, $maskedIp] = $this->requestContext();

        $logger = activity('gavreka')
            ->event('auth_lockout')
            ->withProperties([
                'actor_name' => $targetUser?->name ?? __('admin.system'),
                'locale' => app()->getLocale(),
                'attributes' => [
                    'device' => $device,
                    'masked_ip' => $maskedIp,
                ],
                'changed_fields' => ['device', 'masked_ip'],
            ]);

        if ($targetUser instanceof User) {
            $logger->performedOn($targetUser);
        }

        $logger->log('Authentication rate limit triggered');
    }

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, [self::class, 'handleLogin']);
        $events->listen(Logout::class, [self::class, 'handleLogout']);
        $events->listen(Failed::class, [self::class, 'handleFailed']);
        $events->listen(Lockout::class, [self::class, 'handleLockout']);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function requestContext(): array
    {
        $req = request();
        $ua = $req ? (string) $req->userAgent() : '';
        $ip = $req ? $req->ip() : null;

        $parsed = $this->clientDetails->parse($ua);
        $device = ($parsed['browser'] !== 'Unknown' ? $parsed['browser'] : 'Browser')
            .' · '
            .($parsed['os'] !== 'Unknown' ? $parsed['os'] : 'OS');

        return [$device, ActiveSessionManager::maskIp($ip)];
    }
}
