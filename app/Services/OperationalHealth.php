<?php

namespace App\Services;

use App\Models\PageTranslation;
use App\Models\PostTranslation;
use App\Models\ProjectTranslation;
use App\Models\PublicationStatus;
use App\Models\QueueJobRun;
use App\Models\QueueStatus;
use App\Models\SystemErrorLog;
use App\Models\User;
use App\Services\Queue\QueueWorkflowService;
use App\Support\SurfaceDomains;
use App\Support\UploadLimits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OperationalHealth
{
    /** Scheduled translations overdue longer than this suggest the publish scheduler is stuck. */
    public const SCHEDULE_OVERDUE_MINUTES = 10;

    /** @return array{0: string, 1: string, 2: array<string, int|null>} */
    private function scheduledPublishing(): array
    {
        $scheduled = PublicationStatus::where('code', 'scheduled')->value('id');
        $cutoff = now()->subMinutes(self::SCHEDULE_OVERDUE_MINUTES);
        $overdue = 0;
        $oldest = null;
        foreach ([PostTranslation::class, ProjectTranslation::class, PageTranslation::class] as $class) {
            $query = $class::where('publication_status_id', $scheduled)->where('scheduled_at', '<', $cutoff)->whereHas('content');
            $overdue += (clone $query)->count();
            $first = $query->min('scheduled_at');
            $oldest = $first && (! $oldest || $first < $oldest) ? $first : $oldest;
        }

        return ['scheduled_publishing', $overdue ? 'warn' : 'ok', ['overdue' => $overdue, 'oldest_overdue_minutes' => $oldest ? (int) now()->diffInMinutes($oldest, true) : null]];
    }

    /** @return array{0: string, 1: string, 2: array<string, bool>} */
    private function clientPrivateStorage(): array
    {
        $driver = config('filesystems.disks.client_private.driver');
        $root = config('filesystems.disks.client_private.root');
        if ($driver !== 'local' || ! is_string($root) || $root === '') {
            return ['client_private_storage', 'fail', ['exists' => false, 'writable' => false]];
        }

        $cursor = rtrim($root, DIRECTORY_SEPARATOR);
        $checkedAncestors = 0;
        while ($cursor !== '' && $cursor !== DIRECTORY_SEPARATOR && $checkedAncestors < 6) {
            if (is_link($cursor)) {
                return ['client_private_storage', 'fail', ['exists' => is_dir($root), 'writable' => false]];
            }
            if (file_exists($cursor)) {
                $ok = is_dir($cursor) && is_writable($cursor);

                return ['client_private_storage', $ok ? 'ok' : 'fail', ['exists' => is_dir($root), 'writable' => $ok]];
            }
            $parent = dirname($cursor);
            if ($parent === $cursor) {
                break;
            }
            $cursor = $parent;
            $checkedAncestors++;
        }

        return ['client_private_storage', 'fail', ['exists' => false, 'writable' => false]];
    }

    public function report(): array
    {
        $checks = [];
        $check = function (string $name, string $status, array $details = []) use (&$checks) {
            $checks[$name] = ['status' => $status, 'details' => $details];
        };
        try {
            DB::connection()->getPdo();
            $check('database', 'ok');
            $pending = array_diff(array_map(fn ($p) => basename($p, '.php'), glob(database_path('migrations/*.php'))), DB::table('migrations')->pluck('migration')->all());
            $check('migrations', $pending ? 'fail' : 'ok', ['pending' => count($pending)]);
            $admins = User::permission('dashboard.access')->where('is_active', true)->get();
            $owners = User::role('Owner')->where('is_active', true)->get();
            $missingMfa = $admins->filter(fn ($u) => blank($u->getAppAuthenticationSecret()))->count();
            $missingRecovery = $admins->filter(fn ($u) => filled($u->getAppAuthenticationSecret()) && blank($u->getAppAuthenticationRecoveryCodes()))->count();
            $check('owner_access', $owners->contains(fn ($u) => $u->can('dashboard.access')) ? 'ok' : 'fail', ['active_owners' => $owners->count()]);
            $check('account_mfa', $missingMfa || $missingRecovery ? 'warn' : 'ok', ['active_admins' => $admins->count(), 'without_mfa' => $missingMfa, 'without_recovery_codes' => $missingRecovery]);
            $required = (bool) app(SiteSettings::class)->get('require_2fa', false);
            $check('mfa_policy', $required ? 'ok' : 'warn');
            $check(...$this->scheduledPublishing());
            $check('upload_limit', UploadLimits::settingKb() <= UploadLimits::serverKb() ? 'ok' : 'warn',
                ['setting_kb' => UploadLimits::settingKb(), 'server_kb' => min(UploadLimits::serverKb(), 1048576)]);
            // Informational only: retention is applied manually (gavreka:prune-trash / gavreka:prune-audit / gavreka:prune-error-logs).
            $retention = app(Retention::class);
            $check('retention', 'ok', [
                'trash_retention_days' => Retention::days('trash_retention_days'),
                'trash_candidates' => $retention->trashCandidates(),
                'audit_retention_days' => Retention::days('audit_retention_days'),
                'audit_candidates' => $retention->auditCandidates(),
                'error_log_retention_days' => Retention::errorLogRetentionDays(),
                'error_log_candidates' => $retention->errorLogCandidates(),
                'queue_retention_days' => Retention::queueRetentionDays(),
                'queue_candidates' => $retention->queueCandidates(),
                'technical_log_retention_days' => Retention::technicalLogRetentionDays(),
                'technical_log_candidates' => $retention->technicalLogCandidates(),
                'analytics_retention_days' => Retention::visitRetentionDays(),
                'visit_candidates' => $retention->visitCandidates(),
            ]);
            if (Schema::hasTable('queue_job_runs') && Schema::hasTable('queue_statuses')) {
                $queueWorkflow = app(QueueWorkflowService::class);
                $failedJobs = QueueJobRun::query()->withoutTrashed()->withStatusCode(QueueStatus::CODE_FAILED)->count();
                $activeJobs = QueueJobRun::query()->withoutTrashed()->active()->count();
                $staleJobs = $queueWorkflow->staleCount();
                $hb = $queueWorkflow->heartbeatStatus();
                $queueStatus = $staleJobs > 0 ? 'fail' : (($failedJobs > 0 || ($activeJobs > 0 && ! $hb['healthy'])) ? 'warn' : 'ok');
                $check('queue_worker', $queueStatus, [
                    'active' => $activeJobs,
                    'failed' => $failedJobs,
                    'stale' => $staleJobs,
                    'heartbeat_age_seconds' => $hb['age_seconds'],
                    'connection' => $hb['connection'],
                ]);
            }
            if (Schema::hasTable('system_error_logs') && Schema::hasTable('error_statuses')) {
                $unresolvedErrors = SystemErrorLog::query()->withoutTrashed()->unresolved()->count();
                $highImpactErrors = SystemErrorLog::query()->withoutTrashed()->unresolved()->highImpact()->count();
                $emergencyErrors = SystemErrorLog::query()->withoutTrashed()->unresolved()->where('severity_weight', '>=', 500)->count();
                $errorStatus = $emergencyErrors > 0 ? 'fail' : ($unresolvedErrors > 0 ? 'warn' : 'ok');
                $check('error_logs', $errorStatus, [
                    'unresolved' => $unresolvedErrors,
                    'high_impact_open' => $highImpactErrors,
                    'emergency_open' => $emergencyErrors,
                ]);
            }
        } catch (\Throwable) {
            $check('database_or_account_audit', 'fail');
        }
        $check('storage', is_writable(storage_path()) && is_writable(base_path('bootstrap/cache')) ? 'ok' : 'fail');
        $check(...$this->clientPrivateStorage());
        $free = disk_free_space(storage_path());
        $check('disk_space', $free !== false && $free > 512 * 1024 * 1024 ? 'ok' : 'warn', ['free_mb' => $free === false ? null : (int) ($free / 1048576)]);
        $check('assets', is_file(public_path('build/manifest.json')) ? 'ok' : 'fail');
        $check('storage_link', is_link(public_path('storage')) ? 'ok' : 'warn');
        $check('app_key', filled(config('app.key')) ? 'ok' : 'fail');
        $sessionEncrypted = (bool) config('session.encrypt', false);
        $adminDomain = SurfaceDomains::adminDomain();
        $clientDomain = SurfaceDomains::clientDomain();
        $sessionDomain = trim((string) config('session.domain', ''));
        $sharedSubdomainCookie = $adminDomain !== null && $clientDomain !== null && strcasecmp($adminDomain, $clientDomain) !== 0 && $sessionDomain !== '';
        $check('session_security', ($sessionEncrypted && ! $sharedSubdomainCookie) ? 'ok' : 'warn', [
            'encrypted' => $sessionEncrypted,
            'host_only_cookie' => ! $sharedSubdomainCookie,
        ]);
        $check('debug', config('app.debug') ? (app()->isProduction() ? 'fail' : 'warn') : 'ok');
        $heartbeat = storage_path('app/operations/scheduler-heartbeat.json');
        $age = is_file($heartbeat) ? max(0, time() - filemtime($heartbeat)) : null;
        $check('scheduler', $age !== null && $age <= 180 ? 'ok' : 'warn', ['age_seconds' => $age]);
        $clientTick = storage_path('app/operations/client-project-tick.json');
        $clientTickAge = is_file($clientTick) ? max(0, time() - filemtime($clientTick)) : null;
        $check('client_project_scheduler', $clientTickAge !== null && $clientTickAge <= 900 ? 'ok' : 'warn', ['age_seconds' => $clientTickAge]);
        $reports = glob(storage_path('backups/*/verification.json'));
        $latest = $reports ? max(array_map(function ($path) {
            $report = json_decode(file_get_contents($path), true);

            return strtotime($report['backup_created_at'] ?? '') ?: 0;
        }, $reports)) : null;
        $check('backup', $latest && time() - $latest <= 86400 ? 'ok' : 'warn', ['last_verified_at' => $latest ? gmdate('c', $latest) : null]);

        if ((bool) config('gavreka.backup.offsite.enabled', false)) {
            $offsiteState = storage_path('app/operations/offsite-backup.json');
            $offsiteData = is_file($offsiteState) ? json_decode((string) file_get_contents($offsiteState), true) : null;
            $syncedTs = is_array($offsiteData) ? (strtotime((string) ($offsiteData['synced_at'] ?? '')) ?: null) : null;
            $check('offsite_backup', $syncedTs && (time() - $syncedTs <= 86400) ? 'ok' : 'warn', [
                'last_synced_at' => $syncedTs ? gmdate('c', $syncedTs) : null,
            ]);
        }

        return ['checked_at' => now()->toIso8601String(), 'environment' => app()->environment(), 'checks' => $checks];
    }
}
