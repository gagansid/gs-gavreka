<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\BuyerProfile;
use App\Models\Category;
use App\Models\ClientAttachment;
use App\Models\ClientChecklistItem;
use App\Models\ClientInvitation;
use App\Models\ClientInvitationStatus;
use App\Models\ClientMilestone;
use App\Models\ClientMilestoneStatus;
use App\Models\ClientPaymentStatus;
use App\Models\ClientPaymentSubmission;
use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\ClientProgressComment;
use App\Models\ClientProgressUpdate;
use App\Models\ClientProject;
use App\Models\ClientProjectAddendum;
use App\Models\ClientProjectBuyer;
use App\Models\ClientProjectEstimationNote;
use App\Models\ClientProjectItem;
use App\Models\ClientProjectReview;
use App\Models\ClientProjectRevision;
use App\Models\ClientProjectStatus;
use App\Models\ClientProjectStatusTransition;
use App\Models\ContactMessage;
use App\Models\ContactReply;
use App\Models\ContactStatus;
use App\Models\ErrorSeverity;
use App\Models\ErrorStatus;
use App\Models\MailSenderAccount;
use App\Models\Media;
use App\Models\NavigationItem;
use App\Models\Page;
use App\Models\PageTranslation;
use App\Models\PaymentGateway;
use App\Models\Post;
use App\Models\PostTranslation;
use App\Models\Project;
use App\Models\ProjectStatus;
use App\Models\ProjectTranslation;
use App\Models\PublicationStatus;
use App\Models\PublicationStatusTransition;
use App\Models\QueueChannel;
use App\Models\QueueJobRun;
use App\Models\QueueStatus;
use App\Models\Role;
use App\Models\SystemErrorLog;
use App\Models\Tag;
use App\Models\User;
use App\Models\WebsiteVisit;
use App\Support\ModelRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Manual retention for Trash and audit logs. Nothing here is scheduled: SPEC forbids automatic purge.
 * Trash pruning goes through each model's forceDelete() so the same guards as the dashboard apply
 * (masters in use, system statuses, referenced users, the Owner role); protected records are skipped.
 */
class Retention
{
    /** Children before parents and content before masters, so freed masters can be pruned in the same run. */
    public const TRASH_MODELS = [
        PostTranslation::class, ProjectTranslation::class, PageTranslation::class, PublicationStatusTransition::class, ClientProjectStatusTransition::class,
        ClientAttachment::class, ClientPaymentSubmission::class, ClientPaymentTransaction::class, ClientPaymentTerm::class, PaymentGateway::class,
        ClientProjectReview::class, ClientProjectRevision::class, ClientProgressComment::class, ClientProgressUpdate::class, ClientChecklistItem::class, ClientMilestone::class,
        ClientProjectItem::class, ClientProjectAddendum::class, ClientProjectEstimationNote::class, ClientProjectBuyer::class, ClientInvitation::class, ClientProject::class, BuyerProfile::class,
        Post::class, Project::class, Page::class, NavigationItem::class, ContactReply::class, ContactMessage::class, Media::class, SystemErrorLog::class, QueueJobRun::class,
        Tag::class, Category::class, PublicationStatus::class, ProjectStatus::class, ContactStatus::class, ErrorStatus::class, ErrorSeverity::class, QueueStatus::class, QueueChannel::class,
        ClientInvitationStatus::class, ClientProjectStatus::class, ClientMilestoneStatus::class, ClientPaymentStatus::class,
        MailSenderAccount::class,
        User::class, Role::class,
    ];

    public static function days(string $key): int
    {
        return max(0, min(3650, (int) app(SiteSettings::class)->get($key, 0)));
    }

    /** @return array{days: int, candidates: int, deleted: int, protected: int, models: array<string, int>} */
    public function pruneTrash(bool $execute): array
    {
        $days = self::days('trash_retention_days');
        $result = ['days' => $days, 'candidates' => 0, 'deleted' => 0, 'protected' => 0, 'models' => []];
        if ($days === 0) {
            return $result;
        }
        $cutoff = now('UTC')->subDays($days);
        // A dry run performs the same deletions inside a transaction that is always rolled back.
        DB::beginTransaction();
        try {
            foreach (ModelRegistry::trashModels() as $class) {
                $class::onlyTrashed()->where('deleted_at', '<', $cutoff)->orderBy('deleted_at')->each(function (Model $record) use (&$result, $class) {
                    $result['candidates']++;
                    if ($this->protectedRecord($record)) {
                        $result['protected']++;

                        return;
                    }
                    try {
                        DB::transaction(fn () => $record->forceDelete());
                        $result['deleted']++;
                        $result['models'][class_basename($class)] = ($result['models'][class_basename($class)] ?? 0) + 1;
                    } catch (ValidationException) {
                        $result['protected']++;
                    }
                });
            }
            $execute ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $result;
    }

    private function protectedRecord(Model $record): bool
    {
        if ($record instanceof ClientPaymentTerm && ($record->isPaid() || $record->isRefunded() || $record->paid_at !== null)) {
            return true;
        }
        if ($record instanceof ClientPaymentTransaction && ($record->isPaid() || $record->term?->isPaid() || $record->term?->isRefunded())) {
            return true;
        }
        if ($record instanceof ClientPaymentSubmission && ($record->review_status === ClientPaymentSubmission::STATUS_APPROVED || $record->term?->isPaid())) {
            return true;
        }
        if ($record instanceof PaymentGateway && ($record->transactions()->withTrashed()->exists() || $record->terms()->withTrashed()->exists())) {
            return true;
        }

        return ($record->is_system ?? false) || ($record instanceof Role && $record->name === 'Owner');
    }

    public function trashCandidates(): int
    {
        $days = self::days('trash_retention_days');

        return $days === 0 ? 0 : collect(ModelRegistry::trashModels())->sum(fn ($class) => $class::onlyTrashed()->where('deleted_at', '<', now('UTC')->subDays($days))->count());
    }

    /** @return array{days: int, candidates: int, deleted: int} */
    public function pruneAudit(bool $execute): array
    {
        $days = self::days('audit_retention_days');
        $query = Activity::where('created_at', '<', now('UTC')->subDays(max(1, $days)));
        $candidates = $days === 0 ? 0 : (clone $query)->count();
        $deleted = $execute && $candidates ? $query->delete() : 0;

        return ['days' => $days, 'candidates' => $candidates, 'deleted' => $deleted];
    }

    public function auditCandidates(): int
    {
        return $this->pruneAudit(false)['candidates'];
    }

    public static function errorLogRetentionDays(): int
    {
        $raw = app(SiteSettings::class)->get('error_log_retention_days', 90);

        return max(0, min(3650, (int) $raw));
    }

    /** @return array{days: int, candidates: int, deleted: int, include_open: bool} */
    public function pruneErrorLogs(bool $execute, bool $includeOpen = false): array
    {
        $days = self::errorLogRetentionDays();
        $result = ['days' => $days, 'candidates' => 0, 'deleted' => 0, 'include_open' => $includeOpen];

        if ($days === 0 || ! Schema::hasTable('system_error_logs')) {
            return $result;
        }

        $cutoff = now('UTC')->subDays($days);
        $query = SystemErrorLog::withTrashed()
            ->where('last_occurred_at', '<', $cutoff)
            ->when(! $includeOpen, fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                ->whereNotNull('deleted_at')
                ->orWhereHas('status', fn (Builder $s) => $s->where('is_closed', true))));

        $result['candidates'] = (clone $query)->count();
        if (! $execute || $result['candidates'] === 0) {
            return $result;
        }

        DB::transaction(function () use ($query, &$result): void {
            $query->orderBy('last_occurred_at')->each(function (SystemErrorLog $log) use (&$result): void {
                $log->forceDelete();
                $result['deleted']++;
            });
        });

        return $result;
    }

    public function errorLogCandidates(): int
    {
        return $this->pruneErrorLogs(false)['candidates'];
    }

    public static function queueRetentionDays(): int
    {
        $raw = app(SiteSettings::class)->get('queue_retention_days', 30);

        return max(0, min(3650, (int) $raw));
    }

    /** @return array{days: int, candidates: int, deleted: int, include_failed: bool} */
    public function pruneQueues(bool $execute, bool $includeFailed = false): array
    {
        $days = self::queueRetentionDays();
        $result = ['days' => $days, 'candidates' => 0, 'deleted' => 0, 'include_failed' => $includeFailed];

        if ($days === 0 || ! Schema::hasTable('queue_job_runs') || ! Schema::hasTable('queue_statuses')) {
            return $result;
        }

        $cutoff = now('UTC')->subDays($days);
        $allowedCodes = $includeFailed
            ? [QueueStatus::CODE_COMPLETED, QueueStatus::CODE_CANCELLED, QueueStatus::CODE_FAILED]
            : [QueueStatus::CODE_COMPLETED, QueueStatus::CODE_CANCELLED];

        // Never prune non-terminal active jobs (queued / processing / retrying).
        $query = QueueJobRun::withTrashed()
            ->where(function (Builder $q) use ($cutoff): void {
                $q->where(fn (Builder $f) => $f->whereNotNull('finished_at')->where('finished_at', '<', $cutoff))
                    ->orWhere(fn (Builder $d) => $d->whereNull('finished_at')->where('queued_at', '<', $cutoff));
            })
            ->whereHas('status', fn (Builder $s) => $s->where('is_terminal', true)->whereIn('code', $allowedCodes));

        $result['candidates'] = (clone $query)->count();
        if (! $execute || $result['candidates'] === 0) {
            return $result;
        }

        DB::transaction(function () use ($query, &$result): void {
            $query->orderBy('queued_at')->each(function (QueueJobRun $run) use (&$result): void {
                $run->forceDelete();
                $result['deleted']++;
            });
        });

        return $result;
    }

    public function queueCandidates(): int
    {
        return $this->pruneQueues(false)['candidates'];
    }

    public static function technicalLogRetentionDays(): int
    {
        $raw = app(SiteSettings::class)->get('technical_log_retention_days', 90);

        return max(0, min(3650, (int) $raw));
    }

    /**
     * Manual retention for unbounded technical append-only tables:
     * client_notification_logs, client_payment_webhook_logs, account_verifications, failed_jobs, and read notifications.
     *
     * @return array{days: int, candidates: int, deleted: int, tables: array<string, int>}
     */
    public function pruneTechnicalLogs(bool $execute, ?int $daysOverride = null): array
    {
        $days = $daysOverride !== null
            ? max(0, min(3650, $daysOverride))
            : self::technicalLogRetentionDays();

        $result = ['days' => $days, 'candidates' => 0, 'deleted' => 0, 'tables' => []];
        if ($days === 0) {
            return $result;
        }

        $cutoff = now('UTC')->subDays($days);

        $targets = [
            'client_notification_logs' => fn () => DB::table('client_notification_logs')->where('created_at', '<', $cutoff),
            'client_payment_webhook_logs' => fn () => DB::table('client_payment_webhook_logs')->where('received_at', '<', $cutoff),
            'account_verifications' => fn () => DB::table('account_verifications')->where(function ($q) use ($cutoff): void {
                $q->where('expires_at', '<', $cutoff)
                    ->orWhere(fn ($c) => $c->whereNotNull('consumed_at')->where('consumed_at', '<', $cutoff));
            }),
            'failed_jobs' => fn () => DB::table('failed_jobs')->where('failed_at', '<', $cutoff),
            'notifications' => fn () => DB::table('notifications')->whereNotNull('read_at')->where('read_at', '<', $cutoff),
        ];

        foreach ($targets as $table => $queryBuilder) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $count = (int) $queryBuilder()->count();
            $result['candidates'] += $count;
            $result['tables'][$table] = $count;

            if ($execute && $count > 0) {
                $result['deleted'] += (int) $queryBuilder()->delete();
            }
        }

        // Clean up any orphaned temporary private CSV import files older than 24 hours.
        $importDir = storage_path('app/private/imports');
        if (is_dir($importDir) && ! is_link($importDir)) {
            $staleImportCutoff = now('UTC')->subHours(24)->getTimestamp();
            $staleFiles = 0;
            foreach (glob($importDir.'/*.csv') ?: [] as $csvPath) {
                if (is_file($csvPath) && ! is_link($csvPath) && (int) @filemtime($csvPath) < $staleImportCutoff) {
                    $staleFiles++;
                    if ($execute && @unlink($csvPath)) {
                        $result['deleted']++;
                    }
                }
            }
            if ($staleFiles > 0) {
                $result['candidates'] += $staleFiles;
                $result['tables']['private_import_staging_files'] = $staleFiles;
            }
        }

        return $result;
    }

    public function technicalLogCandidates(): int
    {
        return $this->pruneTechnicalLogs(false)['candidates'];
    }

    public static function visitRetentionDays(): int
    {
        $raw = app(SiteSettings::class)->get('analytics_retention_days', 90);

        return max(1, min(3650, (int) $raw));
    }

    public function visitCandidates(): int
    {
        if (! Schema::hasTable('website_visits')) {
            return 0;
        }

        return WebsiteVisit::where('visited_at', '<', now('UTC')->subDays(self::visitRetentionDays()))->count();
    }
}
