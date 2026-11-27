<?php

namespace App\Jobs\Payment;

use App\Jobs\ManagedJob;
use App\Models\ClientPaymentStatus;
use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\ClientProjectStatus;
use App\Models\QueueChannel;
use App\Services\ClientNotifier;
use App\Services\SiteSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Queued payment follow-up & reconciliation job on the `payment` channel.
 * Supports:
 * - `due_reminder`: idempotent payment due reminder for a specific ClientPaymentTerm.
 * - `reconcile_overdue`: expires stale pending gateway transactions and marks past-due terms overdue with progress tracking.
 */
class ProcessPaymentFollowUpJob extends ManagedJob
{
    public const MODE_DUE_REMINDER = 'due_reminder';

    public const MODE_RECONCILE_OVERDUE = 'reconcile_overdue';

    public function __construct(
        public string $mode = self::MODE_RECONCILE_OVERDUE,
        public ?string $paymentTermId = null,
        public ?string $stage = null,
        public ?int $daysDelta = null,
        public ?string $invoiceLabel = null,
    ) {
        parent::__construct();
    }

    public function queueChannelCode(): string
    {
        return QueueChannel::CODE_PAYMENT;
    }

    public function displayTitle(): string
    {
        if ($this->mode === self::MODE_DUE_REMINDER) {
            return __('queues.jobs.payment_due_reminder', [
                'invoice' => $this->invoiceLabel ?: ($this->paymentTermId ? substr($this->paymentTermId, 0, 8) : '—'),
            ]);
        }

        return __('queues.jobs.payment_reconcile_overdue');
    }

    public function safePayloadSummary(): array
    {
        return array_filter([
            'mode' => $this->mode,
            'payment_term_id' => $this->paymentTermId,
            'invoice' => $this->invoiceLabel,
            'stage' => $this->stage,
            'days_delta' => $this->daysDelta,
        ], fn ($v) => $v !== null);
    }

    public function subjectReference(): ?array
    {
        if ($this->paymentTermId !== null) {
            return [
                'type' => 'ClientPaymentTerm',
                'id' => $this->paymentTermId,
                'label' => $this->invoiceLabel ?: $this->paymentTermId,
            ];
        }

        return [
            'type' => 'ClientPaymentTerm',
            'label' => __('queues.jobs.payment_reconcile_overdue'),
        ];
    }

    public function retrySpec(): ?array
    {
        return [
            'mode' => $this->mode,
            'payment_term_id' => $this->paymentTermId,
            'stage' => $this->stage,
            'days_delta' => $this->daysDelta,
            'invoice_label' => $this->invoiceLabel,
        ];
    }

    public static function fromRetrySpec(array $spec): ?static
    {
        return new static(
            mode: (string) ($spec['mode'] ?? self::MODE_RECONCILE_OVERDUE),
            paymentTermId: is_string($spec['payment_term_id'] ?? null) ? $spec['payment_term_id'] : null,
            stage: is_string($spec['stage'] ?? null) ? $spec['stage'] : null,
            daysDelta: is_numeric($spec['days_delta'] ?? null) ? (int) $spec['days_delta'] : null,
            invoiceLabel: is_string($spec['invoice_label'] ?? null) ? $spec['invoice_label'] : null,
        );
    }

    public function handle(ClientNotifier $notifier, SiteSettings $settings): void
    {
        $this->checkCancellation();

        if ($this->mode === self::MODE_DUE_REMINDER) {
            $this->handleDueReminder($notifier);

            return;
        }

        $this->handleReconcileOverdue($settings);
    }

    private function handleDueReminder(ClientNotifier $notifier): void
    {
        $this->reportProgress(20, __('queues.payment_steps.loading_term'), 0, 1);

        $term = ClientPaymentTerm::query()
            ->with(['status', 'project.status', 'project.assignees', 'project.buyerAccesses.user'])
            ->find($this->paymentTermId);

        if (! $term) {
            throw new RuntimeException('Payment term record could not be found.');
        }

        if ($term->isPaid() || $term->isRefunded()) {
            $this->setResultSummary(['skipped' => true, 'reason' => 'already_settled', 'invoice' => $term->invoice_number]);
            $this->reportProgress(100, __('queues.payment_steps.already_settled'), 1, 1);

            return;
        }

        $this->checkCancellation();
        $this->reportProgress(60, __('queues.payment_steps.sending_reminder'), 0, 1);

        $sent = $notifier->notifyPaymentDueReminder($term, $this->stage ?: 'manual', $this->daysDelta ?? 0);

        $this->setResultSummary([
            'invoice' => $term->invoice_number,
            'stage' => $this->stage ?: 'manual',
            'notifications_dispatched' => $sent,
        ]);
        $this->reportProgress(100, __('queues.payment_steps.reminder_done'), 1, 1);
    }

    private function handleReconcileOverdue(SiteSettings $settings): void
    {
        $nowUtc = now('UTC');
        $zone = (string) $settings->get('timezone', 'Asia/Jakarta');
        $todaySite = CarbonImmutable::now($zone)->toDateString();

        $expiredTransactions = 0;
        $overdueTerms = 0;

        $this->reportProgress(15, __('queues.payment_steps.checking_transactions'));

        if (Schema::hasTable('client_payment_transactions')) {
            $pendingTxs = ClientPaymentTransaction::query()
                ->where('status', ClientPaymentTransaction::STATUS_PENDING)
                ->whereNotNull('expires_at')
                ->where('expires_at', '<', $nowUtc)
                ->orderBy('expires_at')
                ->get();

            $totalTx = $pendingTxs->count();
            foreach ($pendingTxs as $index => $tx) {
                $this->checkCancellation();
                DB::transaction(function () use ($tx, $nowUtc, &$expiredTransactions): void {
                    $locked = ClientPaymentTransaction::query()
                        ->whereKey($tx->getKey())
                        ->where('status', ClientPaymentTransaction::STATUS_PENDING)
                        ->whereNotNull('expires_at')
                        ->where('expires_at', '<', $nowUtc)
                        ->lockForUpdate()
                        ->first();
                    if ($locked) {
                        $locked->forceFill(['status' => ClientPaymentTransaction::STATUS_EXPIRED])->save();
                        $expiredTransactions++;
                    }
                });
                if ($totalTx > 0) {
                    $pct = 15 + (int) round((($index + 1) / $totalTx) * 35);
                    $this->reportProgress($pct, __('queues.payment_steps.checking_transactions'), $index + 1, $totalTx);
                }
            }
        }

        $this->checkCancellation();
        $this->reportProgress(55, __('queues.payment_steps.checking_overdue'));

        if (Schema::hasTable('client_payment_terms') && Schema::hasTable('client_payment_statuses') && Schema::hasTable('client_project_statuses')) {
            $unpaidId = ClientPaymentStatus::query()->where('code', 'unpaid')->value('id');
            $overdueId = ClientPaymentStatus::query()->where('code', 'overdue')->value('id');
            $excludedProjectStatusIds = ClientProjectStatus::query()->whereIn('code', ['cancelled', 'draft'])->pluck('id')->all();

            if ($unpaidId && $overdueId) {
                $terms = ClientPaymentTerm::query()
                    ->where('payment_status_id', $unpaidId)
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '<', $todaySite)
                    ->whereHas('project', function ($query) use ($excludedProjectStatusIds): void {
                        $query->whereNull('deleted_at');
                        if ($excludedProjectStatusIds !== []) {
                            $query->whereNotIn('client_project_status_id', $excludedProjectStatusIds);
                        }
                    })
                    ->orderBy('due_date')
                    ->get();

                $totalTerms = $terms->count();
                foreach ($terms as $index => $term) {
                    $this->checkCancellation();
                    DB::transaction(function () use ($term, $unpaidId, $overdueId, $todaySite, &$overdueTerms): void {
                        $locked = ClientPaymentTerm::query()
                            ->whereKey($term->getKey())
                            ->where('payment_status_id', $unpaidId)
                            ->whereDate('due_date', '<', $todaySite)
                            ->lockForUpdate()
                            ->first();
                        if ($locked) {
                            $locked->forceFill(['payment_status_id' => $overdueId])->save();
                            $overdueTerms++;
                        }
                    });
                    if ($totalTerms > 0) {
                        $pct = 55 + (int) round((($index + 1) / $totalTerms) * 40);
                        $this->reportProgress($pct, __('queues.payment_steps.checking_overdue'), $index + 1, $totalTerms);
                    }
                }
            }
        }

        $this->setResultSummary([
            'expired_transactions' => $expiredTransactions,
            'overdue_terms_marked' => $overdueTerms,
        ]);
        $this->reportProgress(100, __('queues.payment_steps.reconcile_done'));
    }
}
