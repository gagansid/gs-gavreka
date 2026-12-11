<?php

namespace App\Services;

use App\Filament\Shared\ResourceTable;
use App\Filament\Shared\RoleAssignments;
use App\Models\Activity;
use App\Models\User;
use App\Services\Analytics\ClientDetails;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Inspects and revokes active database sessions for an account without ever exposing
 * raw session cookie identifiers (`sessions.id`) to Livewire or HTML views, and
 * summarizes recent authentication & security audit events.
 */
class ActiveSessionManager
{
    public const SECURITY_EVENTS = [
        'auth_login',
        'auth_logout',
        'auth_failed',
        'auth_lockout',
        'session_revoked',
        'sessions_revoked_others',
        'user_sessions_revoked',
        'email_verified',
        'phone_verified',
        'recovery_codes_generated',
        'recovery_code_used',
        'account_recovered',
    ];

    public function __construct(
        private ClientDetails $clientDetails,
        private SiteSettings $settings,
    ) {}

    public function isDatabaseDriver(): bool
    {
        return config('session.driver') === 'database' && $this->hasSessionsTable();
    }

    public function hasSessionsTable(): bool
    {
        $table = (string) config('session.table', 'sessions');

        return $table !== '' && Schema::hasTable($table);
    }

    /**
     * Computes an opaque HMAC token for a session row so raw `sessions.id` never leaves the server.
     */
    public static function tokenForSession(string $sessionId, string $userId): string
    {
        $key = (string) (config('app.key') ?: 'core-session-hmac');

        return substr(hash_hmac('sha256', $userId.':'.$sessionId, $key), 0, 24);
    }

    /**
     * Masks the last octet/segment of an IP address for privacy-safe UI and audit display.
     */
    public static function maskIp(?string $ip): string
    {
        $trimmed = trim((string) ($ip ?? ''));
        if ($trimmed === '') {
            return '—';
        }

        if ($trimmed === '127.0.0.1' || $trimmed === '::1') {
            return $trimmed;
        }

        if (filter_var($trimmed, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $trimmed);

            return $parts[0].'.'.$parts[1].'.'.$parts[2].'.*';
        }

        if (filter_var($trimmed, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $segments = array_values(array_filter(explode(':', $trimmed), static fn (string $s): bool => $s !== ''));
            $head = implode(':', array_slice($segments, 0, 3));

            return ($head !== '' ? $head : 'ipv6').':*';
        }

        return '—';
    }

    /**
     * @return list<array{
     *   token: string,
     *   device_type: string,
     *   icon: string,
     *   browser: string,
     *   os: string,
     *   label: string,
     *   masked_ip: string,
     *   last_active_at: string,
     *   last_active_relative: string,
     *   is_current: bool
     * }>
     */
    public function listForUser(User $user, ?string $currentSessionId = null): array
    {
        if (! $this->hasSessionsTable()) {
            return [];
        }

        $table = (string) config('session.table', 'sessions');
        $zone = ResourceTable::zone();
        $format = ResourceTable::dateTimeFormat();

        $rows = DB::table($table)
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->limit(20)
            ->get(['id', 'ip_address', 'user_agent', 'last_activity']);

        $items = [];
        foreach ($rows as $row) {
            $rawId = (string) $row->id;
            $parsed = $this->clientDetails->parse((string) ($row->user_agent ?? ''));
            $isCurrent = is_string($currentSessionId) && $currentSessionId !== '' && hash_equals($rawId, $currentSessionId);
            $browser = $parsed['browser'] !== 'Unknown' ? $parsed['browser'] : __('security.unknown_browser');
            $os = $parsed['os'] !== 'Unknown' ? $parsed['os'] : __('security.unknown_os');
            $moment = Carbon::createFromTimestampUTC((int) $row->last_activity)->setTimezone($zone);

            $items[] = [
                'token' => self::tokenForSession($rawId, (string) $user->getKey()),
                'device_type' => $parsed['device'],
                'icon' => match ($parsed['device']) {
                    'mobile' => 'heroicon-o-device-phone-mobile',
                    'tablet' => 'heroicon-o-device-tablet',
                    default => 'heroicon-o-computer-desktop',
                },
                'browser' => $browser,
                'os' => $os,
                'label' => $browser.' · '.$os,
                'masked_ip' => self::maskIp(is_string($row->ip_address) ? $row->ip_address : null),
                'last_active_at' => $moment->translatedFormat($format),
                'last_active_relative' => $moment->diffForHumans(),
                'is_current' => $isCurrent,
            ];
        }

        // Always keep current session at the very top when present.
        usort($items, static fn (array $a, array $b): int => $b['is_current'] <=> $a['is_current']);

        return $items;
    }

    /**
     * Revokes a single non-current session matched strictly by user_id and opaque HMAC token.
     */
    public function revokeSingleSession(
        User $actor,
        User $target,
        string $sessionToken,
        ?string $currentSessionId = null,
    ): bool {
        $canAct = $actor->is($target) || (
            $actor->is_active
            && ! $actor->trashed()
            && $actor->can('dashboard.access')
            && $actor->can('users.update')
            && RoleAssignments::canManageUser($actor, $target)
        );
        abort_unless($canAct, 403);

        if ($sessionToken === '' || ! $this->hasSessionsTable()) {
            return false;
        }

        $table = (string) config('session.table', 'sessions');
        $rows = DB::table($table)
            ->where('user_id', $target->getKey())
            ->get(['id', 'ip_address', 'user_agent']);

        $matchedRow = null;
        foreach ($rows as $row) {
            $candidateToken = self::tokenForSession((string) $row->id, (string) $target->getKey());
            if (hash_equals($candidateToken, $sessionToken)) {
                $matchedRow = $row;
                break;
            }
        }

        if ($matchedRow === null) {
            return false;
        }

        if (is_string($currentSessionId) && $currentSessionId !== '' && hash_equals((string) $matchedRow->id, $currentSessionId)) {
            return false;
        }

        $deleted = DB::table($table)
            ->where('user_id', $target->getKey())
            ->where('id', (string) $matchedRow->id)
            ->delete();

        if ($deleted < 1) {
            return false;
        }

        $parsed = $this->clientDetails->parse((string) ($matchedRow->user_agent ?? ''));
        $deviceLabel = ($parsed['browser'] !== 'Unknown' ? $parsed['browser'] : 'Browser')
            .' · '
            .($parsed['os'] !== 'Unknown' ? $parsed['os'] : 'OS');

        activity('gavreka')
            ->performedOn($target)
            ->causedBy($actor)
            ->event('session_revoked')
            ->withProperties([
                'actor_name' => $actor->name,
                'locale' => app()->getLocale(),
                'attributes' => [
                    'device' => $deviceLabel,
                    'masked_ip' => self::maskIp(is_string($matchedRow->ip_address) ? $matchedRow->ip_address : null),
                ],
                'changed_fields' => ['device', 'masked_ip'],
            ])
            ->log('Device session disconnected');

        return true;
    }

    /**
     * Rotates remember_token and disconnects all database sessions except the caller's active session.
     */
    public function revokeOtherSessions(User $user, ?string $currentSessionId = null): int
    {
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        $deleted = 0;
        if ($this->hasSessionsTable()) {
            $query = DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->getKey());

            if (is_string($currentSessionId) && $currentSessionId !== '') {
                $query->where('id', '!=', $currentSessionId);
            }

            $deleted = (int) $query->delete();
        }

        activity('gavreka')
            ->performedOn($user)
            ->causedBy($user)
            ->event('sessions_revoked_others')
            ->withProperties([
                'actor_name' => $user->name,
                'locale' => app()->getLocale(),
                'attributes' => [
                    'revoked_count' => $deleted,
                ],
                'changed_fields' => ['revoked_count'],
            ])
            ->log('Signed out of other devices');

        return $deleted;
    }

    /**
     * Admin/Owner enforcement: rotates target user's remember_token and evicts all active sessions.
     */
    public function revokeAllForUserByAdmin(User $actor, User $target): int
    {
        $allowed = $actor->is_active
            && ! $actor->trashed()
            && ! $actor->is($target)
            && $actor->can('dashboard.access')
            && $actor->can('users.update')
            && RoleAssignments::canManageUser($actor, $target);

        abort_unless($allowed, 403);

        $target->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        $deleted = 0;
        if ($this->hasSessionsTable()) {
            $deleted = (int) DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $target->getKey())
                ->delete();
        }

        activity('gavreka')
            ->performedOn($target)
            ->causedBy($actor)
            ->event('user_sessions_revoked')
            ->withProperties([
                'actor_name' => $actor->name,
                'locale' => app()->getLocale(),
                'attributes' => [
                    'name' => $target->name,
                    'revoked_count' => $deleted,
                ],
                'changed_fields' => ['revoked_count'],
            ])
            ->log('All user sessions revoked by admin');

        return $deleted;
    }

    /**
     * @return list<array{
     *   event: string,
     *   label: string,
     *   tone: string,
     *   detail: string,
     *   time: string,
     *   relative: string
     * }>
     */
    public function recentSecurityEvents(User $user, int $limit = 6): array
    {
        if (! Schema::hasTable('activity_log')) {
            return [];
        }

        $zone = ResourceTable::zone();
        $format = ResourceTable::dateTimeFormat();

        $records = Activity::query()
            ->whereIn('event', self::SECURITY_EVENTS)
            ->where(function ($q) use ($user): void {
                $q->where(fn ($s) => $s->where('subject_type', User::class)->where('subject_id', $user->getKey()))
                    ->orWhere(fn ($c) => $c->where('causer_type', User::class)->where('causer_id', $user->getKey()));
            })
            ->latest('created_at')
            ->limit(max(1, min(20, $limit)))
            ->get();

        $events = [];
        foreach ($records as $record) {
            $event = (string) $record->event;
            $attrs = (array) ($record->properties['attributes'] ?? []);
            $parts = array_values(array_filter([
                isset($attrs['device']) && is_string($attrs['device']) ? $attrs['device'] : null,
                isset($attrs['masked_ip']) && is_string($attrs['masked_ip']) && $attrs['masked_ip'] !== '—' ? $attrs['masked_ip'] : null,
                isset($attrs['revoked_count']) ? __('security.revoked_count_inline', ['count' => (int) $attrs['revoked_count']]) : null,
            ]));

            $moment = $record->created_at?->copy()->setTimezone($zone);

            $events[] = [
                'event' => $event,
                'label' => __('admin.events.'.$event),
                'tone' => match ($event) {
                    'auth_login', 'email_verified', 'phone_verified' => 'success',
                    'auth_failed', 'auth_lockout', 'user_sessions_revoked' => 'danger',
                    'recovery_code_used', 'account_recovered', 'session_revoked', 'sessions_revoked_others' => 'warning',
                    default => 'info',
                },
                'detail' => $parts !== [] ? implode(' · ', $parts) : (string) ($record->properties['actor_name'] ?? $user->name),
                'time' => $moment ? $moment->translatedFormat($format) : '—',
                'relative' => $moment ? $moment->diffForHumans() : '',
            ];
        }

        return $events;
    }
}
