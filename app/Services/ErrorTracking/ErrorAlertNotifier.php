<?php

namespace App\Services\ErrorTracking;

use App\Filament\Resources\SystemErrorLogResource;
use App\Jobs\Email\SendQueuedMailJob;
use App\Mail\SystemErrorAlertMail;
use App\Models\SystemErrorLog;
use App\Models\User;
use App\Services\MailSenderResolver;
use App\Services\SiteSettings;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Dispatches in-app (and optional SMTP email) alerts to eligible admins for critical/emergency
 * or regressed errors with anti-spam cooldown protection.
 */
class ErrorAlertNotifier
{
    public const COOLDOWN_MINUTES = 15;

    public function notifyIfEligible(SystemErrorLog $log, bool $isRegression = false): void
    {
        try {
            $log->loadMissing(['severity', 'status']);
            $isHighImpact = ($log->severity?->isHighImpact() ?? false) || $log->severity_weight >= 400;

            if (! $isHighImpact && ! $isRegression) {
                return;
            }

            if (
                ! $isRegression
                && $log->last_notified_at !== null
                && $log->last_notified_at->gt(now('UTC')->subMinutes(self::COOLDOWN_MINUTES))
            ) {
                return;
            }

            $recipients = User::permission('error_logs.view')
                ->where('is_active', true)
                ->get()
                ->filter(fn (User $user): bool => $user->can('dashboard.access'));

            if ($recipients->isEmpty()) {
                return;
            }

            $url = $this->detailUrl($log);

            foreach ($recipients as $user) {
                $locale = $this->userLocale($user);
                $severityLabel = (string) ($log->severity?->name[$locale] ?? $log->severity?->code ?? 'Critical');
                $titleKey = $isRegression ? 'error_logs.notify_regressed_title' : 'error_logs.notify_critical_title';

                $notification = Notification::make()
                    ->danger()
                    ->title(__($titleKey, [
                        'severity' => $severityLabel,
                        'code' => $log->reference_code,
                    ], $locale))
                    ->body($log->title)
                    ->actions($url !== null ? [
                        Action::make('inspect')
                            ->label(__('error_logs.open_detail', [], $locale))
                            ->url($url),
                    ] : [])
                    ->toDatabase();

                $user->notifyNow($notification);
            }

            $this->maybeSendEmailAlerts($log, $recipients, $isRegression, $url);

            $log->forceFill(['last_notified_at' => now('UTC')])->saveQuietly();
        } catch (\Throwable) {
            // Never let alert delivery throw or cascade into another error.
        }
    }

    /**
     * @param  Collection<int, User>  $recipients
     */
    private function maybeSendEmailAlerts(SystemErrorLog $log, $recipients, bool $isRegression, ?string $url): void
    {
        $settings = app(SiteSettings::class);
        if (! (bool) $settings->get('error_log_email_alert', false)) {
            return;
        }

        if (! app(MailSenderResolver::class)->isAvailable(null, 'error_alert')) {
            return;
        }

        $useQueue = (bool) $settings->get('queue_async_mail', true);

        foreach ($recipients as $user) {
            if (blank($user->email)) {
                continue;
            }
            try {
                if ($useQueue) {
                    SendQueuedMailJob::dispatch(
                        kind: SendQueuedMailJob::KIND_ERROR_ALERT,
                        recipientEmail: (string) $user->email,
                        subjectLabel: $log->reference_code,
                        mailData: [
                            'error_log_id' => $log->id,
                            'user_id' => $user->id,
                            'is_regression' => $isRegression,
                            'detail_url' => $url,
                            'locale' => $this->userLocale($user),
                        ],
                        purpose: 'error_alert',
                    );
                } else {
                    $resolved = app(MailSenderResolver::class)->apply(null, 'error_alert');
                    if ($resolved === null) {
                        continue;
                    }
                    try {
                        $mail = new SystemErrorAlertMail($log, $user, $isRegression, $url);
                        if (filled($resolved['from_address'] ?? null)) {
                            $mail->from((string) $resolved['from_address'], filled($resolved['from_name'] ?? null) ? (string) $resolved['from_name'] : null);
                        }
                        if (($resolved['mode'] ?? 'global') !== 'global' && filled($resolved['reply_to'] ?? null)) {
                            $mail->replyTo((string) $resolved['reply_to'], filled($resolved['user_name'] ?? null) ? (string) $resolved['user_name'] : null);
                        }
                        Mail::to($user->email)->send($mail);
                    } finally {
                        MailSenderResolver::restoreGlobal();
                    }
                }
            } catch (\Throwable) {
                // Swallow email alert errors so we never recurse into mail failure tracking.
            }
        }
    }

    private function detailUrl(SystemErrorLog $log): ?string
    {
        try {
            return SystemErrorLogResource::getUrl('view', ['record' => $log], panel: 'admin');
        } catch (\Throwable) {
            return null;
        }
    }

    private function userLocale(User $user): string
    {
        $supported = array_keys(config('gavreka.locales', ['id' => 'Indonesia', 'en' => 'English']));

        return in_array($user->locale, $supported, true) ? $user->locale : (string) config('app.locale', 'id');
    }
}
