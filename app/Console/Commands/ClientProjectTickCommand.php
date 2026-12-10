<?php

namespace App\Console\Commands;

use App\Models\ClientInvitation;
use App\Models\ClientInvitationStatus;
use App\Models\ClientPaymentStatus;
use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\ClientProjectStatus;
use App\Services\ClientNotifier;
use App\Services\SiteSettings;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Scheduled maintenance tick for Client Projects (registered every 5 minutes in routes/console.php):
 * 1) Marks expired pending invitations as `expired`.
 * 2) Marks expired pending gateway transactions as `expired`.
 * 3) Marks past-due unpaid payment terms on active projects as `overdue`.
 * 4) Dispatches idempotent payment due reminders (H-N, H-0, H+1, H+7) via ClientNotifier dedupe_key.
 * 5) Writes a secret-free heartbeat file for OperationalHealth monitoring.
 */
class ClientProjectTickCommand extends Command
{
    protected $signature = 'gavreka:client-project-tick';

    protected $aliases = ['core:client-project-tick'];

    protected $description = 'Expire stale invitations/transactions, mark overdue terms, and send idempotent due reminders';

    public function handle(SiteSettings $settings, ClientNotifier $notifier): int
    {
        $nowUtc = now('UTC');
        $zone = (string) $settings->get('timezone', 'Asia/Jakarta');

        $expiredInvitations = $this->expireInvitations($nowUtc);
        $expiredTransactions = $this->expireTransactions($nowUtc);
        $overdueTerms = $this->markOverdueTerms($zone);
        $remindersSent = $this->sendDueReminders($settings, $notifier, $zone);

        $this->writeHeartbeat([
            'ran_at' => $nowUtc->toIso8601String(),
            'expired_invitations' => $expiredInvitations,
            'expired_transactions' => $expiredTransactions,
            'overdue_terms' => $overdueTerms,
            'reminders_sent' => $remindersSent,
        ]);

        $this->info(sprintf(
            'Client project tick complete: %d invitation(s) expired, %d transaction(s) expired, %d term(s) overdue, %d reminder(s) dispatched.',
            $expiredInvitations,
            $expiredTransactions,
            $overdueTerms,
            $remindersSent,
        ));

        return self::SUCCESS;
    }

    private function expireInvitations(Carbon $nowUtc): int
    {
        if (! Schema::hasTable('client_invitations') || ! Schema::hasTable('client_invitation_statuses')) {
            return 0;
        }

        $pendingId = ClientInvitationStatus::query()->where('code', 'pending')->value('id');
        $expiredId = ClientInvitationStatus::query()->where('code', 'expired')->value('id');
        if (! $pendingId || ! $expiredId) {
            return 0;
        }

        $count = 0;
        ClientInvitation::query()
            ->where('invitation_status_id', $pendingId)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '<', $nowUtc)
            ->orderBy('expires_at')
            ->each(function (ClientInvitation $invitation) use ($pendingId, $expiredId, $nowUtc, &$count): void {
                DB::transaction(function () use ($invitation, $pendingId, $expiredId, $nowUtc, &$count): void {
                    $locked = ClientInvitation::query()
                        ->whereKey($invitation->getKey())
                        ->where('invitation_status_id', $pendingId)
                        ->whereNull('accepted_at')
                        ->whereNull('revoked_at')
                        ->where('expires_at', '<', $nowUtc)
                        ->lockForUpdate()
                        ->first();

                    if (! $locked) {
                        return;
                    }

                    $locked->forceFill(['invitation_status_id' => $expiredId])->save();
                    $count++;
                });
            });

        return $count;
    }

    private function expireTransactions(Carbon $nowUtc): int
    {
        if (! Schema::hasTable('client_payment_transactions')) {
            return 0;
        }

        $count = 0;
        ClientPaymentTransaction::query()
            ->where('status', ClientPaymentTransaction::STATUS_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', $nowUtc)
            ->orderBy('expires_at')
            ->each(function (ClientPaymentTransaction $tx) use ($nowUtc, &$count): void {
                DB::transaction(function () use ($tx, $nowUtc, &$count): void {
                    $locked = ClientPaymentTransaction::query()
                        ->whereKey($tx->getKey())
                        ->where('status', ClientPaymentTransaction::STATUS_PENDING)
                        ->whereNotNull('expires_at')
                        ->where('expires_at', '<', $nowUtc)
                        ->lockForUpdate()
                        ->first();

                    if (! $locked) {
                        return;
                    }

                    $locked->forceFill(['status' => ClientPaymentTransaction::STATUS_EXPIRED])->save();
                    $count++;
                });
            });

        return $count;
    }

    private function markOverdueTerms(string $zone): int
    {
        if (
            ! Schema::hasTable('client_payment_terms')
            || ! Schema::hasTable('client_payment_statuses')
            || ! Schema::hasTable('client_project_statuses')
        ) {
            return 0;
        }

        $unpaidId = ClientPaymentStatus::query()->where('code', 'unpaid')->value('id');
        $overdueId = ClientPaymentStatus::query()->where('code', 'overdue')->value('id');
        if (! $unpaidId || ! $overdueId) {
            return 0;
        }

        $excludedProjectStatusIds = ClientProjectStatus::query()
            ->whereIn('code', ['cancelled', 'draft'])
            ->pluck('id')
            ->all();

        $todaySite = CarbonImmutable::now($zone)->toDateString();
        $count = 0;

        ClientPaymentTerm::query()
            ->where('payment_status_id', $unpaidId)
            ->whereNotNull('due_date')
            ->where('due_date', '<', $todaySite)
            ->whereHas('project', function ($query) use ($excludedProjectStatusIds): void {
                $query->whereNull('deleted_at');
                if ($excludedProjectStatusIds !== []) {
                    $query->whereNotIn('client_project_status_id', $excludedProjectStatusIds);
                }
            })
            ->orderBy('due_date')
            ->each(function (ClientPaymentTerm $term) use ($unpaidId, $overdueId, $todaySite, &$count): void {
                DB::transaction(function () use ($term, $unpaidId, $overdueId, $todaySite, &$count): void {
                    $locked = ClientPaymentTerm::query()
                        ->whereKey($term->getKey())
                        ->where('payment_status_id', $unpaidId)
                        ->where('due_date', '<', $todaySite)
                        ->lockForUpdate()
                        ->first();

                    if (! $locked) {
                        return;
                    }

                    $locked->forceFill(['payment_status_id' => $overdueId])->save();
                    $count++;
                });
            });

        return $count;
    }

    private function sendDueReminders(SiteSettings $settings, ClientNotifier $notifier, string $zone): int
    {
        if (
            ! (bool) $settings->get('client_payment_reminder_enabled', true)
            || ! Schema::hasTable('client_payment_terms')
            || ! Schema::hasTable('client_payment_statuses')
            || ! Schema::hasTable('client_project_statuses')
        ) {
            return 0;
        }

        $daysBefore = max(1, min(14, (int) $settings->get('client_payment_reminder_days_before', 3)));
        $eligiblePaymentStatusIds = ClientPaymentStatus::query()
            ->whereIn('code', ['unpaid', 'overdue', 'rejected'])
            ->pluck('id')
            ->all();

        if ($eligiblePaymentStatusIds === []) {
            return 0;
        }

        $excludedProjectStatusIds = ClientProjectStatus::query()
            ->whereIn('code', ['cancelled', 'draft'])
            ->pluck('id')
            ->all();

        $todaySite = CarbonImmutable::now($zone)->startOfDay();
        $minDueDate = $todaySite->subDays(7)->toDateString();
        $maxDueDateExclusive = $todaySite->addDays($daysBefore + 1)->toDateString();
        $sent = 0;

        $terms = ClientPaymentTerm::query()
            ->whereIn('payment_status_id', $eligiblePaymentStatusIds)
            ->whereNotNull('due_date')
            ->where('due_date', '>=', $minDueDate)
            ->where('due_date', '<', $maxDueDateExclusive)
            ->whereHas('project', function ($query) use ($excludedProjectStatusIds): void {
                $query->whereNull('deleted_at');
                if ($excludedProjectStatusIds !== []) {
                    $query->whereNotIn('client_project_status_id', $excludedProjectStatusIds);
                }
            })
            ->with(['status', 'project.status', 'project.assignees', 'project.buyerAccesses.user'])
            ->get();

        foreach ($terms as $term) {
            $dueDate = CarbonImmutable::parse($term->due_date->toDateString(), $zone)->startOfDay();
            $diffDays = (int) $todaySite->diffInDays($dueDate, false);

            $stage = match ($diffDays) {
                $daysBefore => 'h-'.$daysBefore,
                0 => 'h-0',
                -1 => 'h+1',
                -7 => 'h+7',
                default => null,
            };

            if ($stage === null) {
                continue;
            }

            $sent += $notifier->notifyPaymentDueReminder($term, $stage, $diffDays);
        }

        return $sent;
    }

    /** @param  array<string, mixed>  $payload */
    private function writeHeartbeat(array $payload): void
    {
        $dir = storage_path('app/operations');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        $path = $dir.'/client-project-tick.json';
        if (file_put_contents($path, json_encode($payload, JSON_THROW_ON_ERROR), LOCK_EX) !== false) {
            chmod($path, 0600);
        }
    }
}
