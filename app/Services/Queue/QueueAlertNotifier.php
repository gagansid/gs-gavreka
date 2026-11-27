<?php

namespace App\Services\Queue;

use App\Filament\Resources\QueueJobRunResource;
use App\Models\QueueJobRun;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/**
 * Sends synchronous in-app bell alerts to eligible admins when a queued job fails permanently,
 * with per-channel/job-class anti-spam cooldown protection.
 */
class QueueAlertNotifier
{
    public const COOLDOWN_MINUTES = 15;

    public function notifyFailed(QueueJobRun $run): void
    {
        try {
            $run->loadMissing(['channel', 'status']);

            $recentAlert = QueueJobRun::query()
                ->withoutTrashed()
                ->where('queue_channel_id', $run->queue_channel_id)
                ->where('job_class', $run->job_class)
                ->whereNotNull('last_notified_at')
                ->where('last_notified_at', '>', now('UTC')->subMinutes(self::COOLDOWN_MINUTES))
                ->exists();

            if ($recentAlert) {
                return;
            }

            $recipients = User::permission('queues.view')
                ->where('is_active', true)
                ->get()
                ->filter(fn (User $user): bool => $user->can('dashboard.access'));

            if ($recipients->isEmpty()) {
                return;
            }

            $url = $this->detailUrl($run);

            foreach ($recipients as $user) {
                $locale = $this->userLocale($user);
                $channelLabel = (string) ($run->channel?->name[$locale] ?? $run->channel?->code ?? 'Queue');

                $notification = Notification::make()
                    ->danger()
                    ->title(__('queues.notify_failed_title', [
                        'channel' => $channelLabel,
                        'code' => $run->reference_code,
                    ], $locale))
                    ->body(e($run->display_name))
                    ->actions($url !== null ? [
                        Action::make('inspect')
                            ->label(__('queues.open_detail', [], $locale))
                            ->url($url),
                    ] : [])
                    ->toDatabase();

                $user->notifyNow($notification);
            }

            $run->forceFill(['last_notified_at' => now('UTC')])->saveQuietly();
        } catch (\Throwable) {
            // Never let alert delivery throw or cascade during job failure handling.
        }
    }

    private function detailUrl(QueueJobRun $run): ?string
    {
        try {
            return QueueJobRunResource::getUrl('view', ['record' => $run], panel: 'admin');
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
