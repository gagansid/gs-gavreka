<?php

namespace App\Services\ClientNotifications;

use App\Models\ClientPaymentSubmission;
use App\Models\ClientPaymentTerm;
use App\Models\ClientProject;
use App\Models\User;
use App\Services\ClientNotifier;
use App\Support\Money;
use Illuminate\Support\Str;

/**
 * Handles financial & payment notifications (strictly isolated from Developers without payment permissions).
 */
class PaymentNotifications
{
    public function __construct(private ClientNotificationDispatcher $dispatcher) {}

    /**
     * Event 14: `payment.invoice_issued` — Buyers + Lead PIC CC (ONLY if Lead PIC has financial permission; never Developers).
     */
    public function notifyInvoiceIssued(ClientPaymentTerm $term, ?User $actor = null): void
    {
        $term->loadMissing(['project.status', 'project.assignees', 'project.buyerAccesses.user']);
        $project = $term->project;
        if (! $project instanceof ClientProject) {
            return;
        }

        $formattedAmount = Money::format((int) $term->amount, $term->currency);
        $dueText = $term->due_date?->format('Y-m-d');

        if ((bool) $project->status?->is_visible_to_buyer) {
            $this->dispatcher->dispatchToUsers(
                recipients: $this->dispatcher->activeProjectBuyers($project),
                eventCode: ClientNotifier::EVENT_PAYMENT_INVOICE_ISSUED,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: 'info',
                ctaUrl: $this->dispatcher->clientProjectUrl($project, 'payments'),
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_invoice_issued_title', [], $locale),
                    'body' => __('client.notify_invoice_issued_body', [
                        'invoice' => $term->invoice_number,
                        'title' => $term->title,
                        'amount' => $formattedAmount,
                    ], $locale),
                    'cta_label' => __('client.pay_now_btn', [], $locale),
                    'meta' => array_filter([
                        __('client.project_code', [], $locale) => $project->code,
                        __('client.invoice_number', [], $locale) => $term->invoice_number,
                        __('client.term_amount', [], $locale) => $formattedAmount,
                        __('client.due_date', [], $locale) => $dueText,
                    ], fn (mixed $v): bool => filled($v)),
                ],
            );
        }

        if ($actor instanceof User) {
            $this->dispatcher->ccLeadOnCollaboratorAction(
                project: $project,
                actor: $actor,
                eventCode: ClientNotifier::EVENT_PAYMENT_INVOICE_ISSUED,
                tone: 'info',
                tab: 'payments',
                requireFinancialPermission: true,
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_invoice_issued_title', [], $locale),
                    'body' => __('client.notify_invoice_issued_body', [
                        'invoice' => $term->invoice_number,
                        'title' => $term->title,
                        'amount' => $formattedAmount,
                    ], $locale),
                    'cta_label' => __('client.mail_cta_open_payments_admin', [], $locale),
                    'meta' => [
                        __('client.project_code', [], $locale) => $project->code,
                        __('client.invoice_number', [], $locale) => $term->invoice_number,
                        __('client.term_amount', [], $locale) => $formattedAmount,
                    ],
                ],
            );
        }
    }

    /**
     * Event 15: `payment.due_reminder` — 100% idempotent via dedupe_key `payment_due:{stage}:{term_id}:...`.
     * Sends to active buyers for all stages, plus financial team (NEVER Developers) for overdue stages.
     */
    public function notifyPaymentDueReminder(ClientPaymentTerm $term, string $stage, int $diffDays): int
    {
        $term->loadMissing(['project.status', 'project.assignees', 'project.buyerAccesses.user']);
        $project = $term->project;
        if (! $project instanceof ClientProject) {
            return 0;
        }

        $formattedAmount = Money::format((int) $term->amount, $term->currency);
        $dueStr = $term->due_date?->format('Y-m-d') ?? '—';
        $dedupeBase = "payment_due:{$stage}:{$term->id}";
        $isOverdue = $diffDays < 0;
        $tone = $isOverdue ? 'danger' : 'warning';

        $dispatched = 0;

        $buyerPayload = fn (string $locale): array => [
            'title' => __($isOverdue ? 'client.notify_payment_overdue_title' : 'client.notify_payment_due_reminder_title', [], $locale),
            'body' => __($isOverdue
                ? 'client.notify_payment_overdue_body'
                : ($diffDays === 0 ? 'client.notify_payment_due_today_body' : 'client.notify_payment_due_upcoming_body'), [
                    'invoice' => $term->invoice_number,
                    'title' => $term->title,
                    'amount' => $formattedAmount,
                    'due_date' => $dueStr,
                    'days' => (string) abs($diffDays),
                ], $locale),
            'cta_label' => __('client.pay_now_btn', [], $locale),
            'meta' => [
                __('client.project_code', [], $locale) => $project->code,
                __('client.invoice_number', [], $locale) => $term->invoice_number,
                __('client.term_amount', [], $locale) => $formattedAmount,
                __('client.due_date', [], $locale) => $dueStr,
            ],
        ];

        if ((bool) $project->status?->is_visible_to_buyer) {
            $dispatched += $this->dispatcher->dispatchToUsers(
                recipients: $this->dispatcher->activeProjectBuyers($project),
                eventCode: ClientNotifier::EVENT_PAYMENT_DUE_REMINDER,
                surface: 'client',
                actor: null,
                project: $project,
                tone: $tone,
                ctaUrl: $this->dispatcher->clientProjectUrl($project, 'payments'),
                payloadBuilder: $buyerPayload,
                dedupeBase: $dedupeBase,
            );
        }

        if ($isOverdue) {
            $dispatched += $this->dispatcher->dispatchToUsers(
                recipients: $this->dispatcher->financialTeamRecipients($project),
                eventCode: ClientNotifier::EVENT_PAYMENT_DUE_REMINDER,
                surface: 'admin',
                actor: null,
                project: $project,
                tone: 'danger',
                ctaUrl: $this->dispatcher->adminProjectUrl($project, 'payments'),
                payloadBuilder: fn (string $locale): array => [
                    'title' => __('client.notify_payment_overdue_title', [], $locale),
                    'body' => __('client.notify_payment_overdue_body', [
                        'invoice' => $term->invoice_number,
                        'title' => $term->title,
                        'amount' => $formattedAmount,
                        'due_date' => $dueStr,
                        'days' => (string) abs($diffDays),
                    ], $locale),
                    'cta_label' => __('client.mail_cta_open_payments_admin', [], $locale),
                    'meta' => [
                        __('client.project_code', [], $locale) => $project->code,
                        __('client.invoice_number', [], $locale) => $term->invoice_number,
                        __('client.term_amount', [], $locale) => $formattedAmount,
                        __('client.due_date', [], $locale) => $dueStr,
                    ],
                ],
                dedupeBase: $dedupeBase,
            );
        }

        return $dispatched;
    }

    /**
     * Manual payment reminder triggered by Finance/PIC/Admin with optional note and custom billing sender.
     * Records a `manual_reminder:{term_id}:{stamp}` dedupe key so cooldown enforcement is exact.
     */
    public function notifyPaymentManualReminder(
        ClientPaymentTerm $term,
        User $actor,
        ?string $customNote = null,
        ?string $senderKey = null,
    ): int {
        $term->loadMissing(['project.status', 'project.assignees', 'project.buyerAccesses.user']);
        $project = $term->project;
        if (! $project instanceof ClientProject || ! (bool) $project->status?->is_visible_to_buyer) {
            return 0;
        }

        $formattedAmount = Money::format((int) $term->amount, $term->currency);
        $dueStr = $term->due_date?->format('Y-m-d') ?? '—';
        $dedupeBase = 'manual_reminder:'.$term->id.':'.now('UTC')->format('YmdHis');

        return $this->dispatcher->dispatchToUsers(
            recipients: $this->dispatcher->activeProjectBuyers($project),
            eventCode: ClientNotifier::EVENT_PAYMENT_DUE_REMINDER,
            surface: 'client',
            actor: $actor,
            project: $project,
            tone: 'warning',
            ctaUrl: $this->dispatcher->clientProjectUrl($project, 'payments'),
            payloadBuilder: fn (string $locale): array => [
                'title' => __('client.notify_payment_manual_reminder_title', [], $locale),
                'body' => __('client.notify_payment_manual_reminder_body', [
                    'invoice' => $term->invoice_number,
                    'title' => $term->title,
                    'amount' => $formattedAmount,
                    'due_date' => $dueStr,
                ], $locale).(filled($customNote) ? ' — "'.Str::limit((string) $customNote, 240).'"' : ''),
                'cta_label' => __('client.pay_now_btn', [], $locale),
                'meta' => array_filter([
                    __('client.project_code', [], $locale) => $project->code,
                    __('client.invoice_number', [], $locale) => $term->invoice_number,
                    __('client.term_amount', [], $locale) => $formattedAmount,
                    __('client.due_date', [], $locale) => $dueStr,
                    __('client.notify_payment_manual_reminder_note_label', [], $locale) => filled($customNote) ? Str::limit((string) $customNote, 300) : null,
                ], fn (mixed $v): bool => filled($v)),
            ],
            dedupeBase: $dedupeBase,
            senderKey: $senderKey,
        );
    }

    /**
     * Event 16: `payment.proof_submitted` — Financial team ONLY (strictly excludes Developers).
     */
    public function notifyPaymentProofSubmitted(
        ClientPaymentTerm $term,
        ClientPaymentSubmission $submission,
        User $buyer,
    ): void {
        $term->loadMissing(['project.assignees']);
        $project = $term->project;
        if (! $project instanceof ClientProject) {
            return;
        }

        $formattedAmount = Money::format((int) $submission->transfer_amount, $term->currency);

        $this->dispatcher->dispatchToUsers(
            recipients: $this->dispatcher->financialTeamRecipients($project),
            eventCode: ClientNotifier::EVENT_PAYMENT_PROOF_SUBMITTED,
            surface: 'admin',
            actor: $buyer,
            project: $project,
            tone: 'warning',
            ctaUrl: $this->dispatcher->adminProjectUrl($project, 'payments'),
            payloadBuilder: fn (string $locale): array => [
                'title' => __('client.notify_proof_submitted_title', [], $locale),
                'body' => __('client.notify_proof_submitted_body', [
                    'buyer' => $buyer->name,
                    'invoice' => $term->invoice_number,
                    'amount' => $formattedAmount,
                ], $locale),
                'cta_label' => __('client.review_manual_proof', [], $locale),
                'meta' => [
                    __('client.project_code', [], $locale) => $project->code,
                    __('client.invoice_number', [], $locale) => $term->invoice_number,
                    __('client.transfer_amount', [], $locale) => $formattedAmount,
                    __('client.sender_bank_name', [], $locale) => $submission->sender_bank_name,
                ],
            ],
        );
    }

    /**
     * Event 17: `payment.verified_or_rejected` — covers gateway webhook auto-settlement,
     * manual proof verification, manual proof rejection, and refunds. Strictly excludes Developers!
     */
    public function notifyPaymentOutcome(
        ClientPaymentTerm $term,
        string $outcome,
        ?User $actor = null,
        ?string $reason = null,
    ): void {
        $term->loadMissing(['project.status', 'project.assignees', 'project.buyerAccesses.user']);
        $project = $term->project;
        if (! $project instanceof ClientProject) {
            return;
        }

        $formattedAmount = Money::format((int) $term->amount, $term->currency);
        $modeLabel = $term->isSandboxPaid() ? ' [SANDBOX]' : '';

        $tone = match ($outcome) {
            'settled', 'verified' => 'success',
            'rejected' => 'danger',
            default => 'warning',
        };

        $buildPayload = fn (string $locale, bool $forBuyer): array => [
            'title' => match ($outcome) {
                'settled' => __('client.notify_payment_settled_title', [], $locale),
                'verified' => __('client.notify_payment_verified_title', [], $locale),
                'rejected' => __('client.notify_payment_rejected_title', [], $locale),
                default => __('client.notify_payment_refunded_title', [], $locale),
            },
            'body' => match ($outcome) {
                'settled' => __('client.notify_payment_settled_body', [
                    'invoice' => $term->invoice_number,
                    'receipt' => (string) $term->receipt_number,
                    'amount' => $formattedAmount,
                    'mode' => $modeLabel,
                ], $locale),
                'verified' => __('client.notify_payment_verified_body', [
                    'invoice' => $term->invoice_number,
                    'receipt' => (string) $term->receipt_number,
                    'amount' => $formattedAmount,
                ], $locale),
                'rejected' => __('client.notify_payment_rejected_body', [
                    'invoice' => $term->invoice_number,
                    'reason' => (string) $reason,
                ], $locale),
                default => __('client.notify_payment_refunded_body', [
                    'invoice' => $term->invoice_number,
                    'amount' => $formattedAmount,
                ], $locale),
            },
            'cta_label' => $forBuyer
                ? __('client.mail_cta_open_payments_client', [], $locale)
                : __('client.mail_cta_open_payments_admin', [], $locale),
            'meta' => array_filter([
                __('client.project_code', [], $locale) => $project->code,
                __('client.invoice_number', [], $locale) => $term->invoice_number,
                __('client.receipt_number', [], $locale) => filled($term->receipt_number) ? (string) $term->receipt_number : null,
                __('client.term_amount', [], $locale) => $formattedAmount,
            ], fn (mixed $v): bool => filled($v)),
        ];

        if ((bool) $project->status?->is_visible_to_buyer) {
            $this->dispatcher->dispatchToUsers(
                recipients: $this->dispatcher->activeProjectBuyers($project),
                eventCode: ClientNotifier::EVENT_PAYMENT_VERIFIED_OR_REJECTED,
                surface: 'client',
                actor: $actor,
                project: $project,
                tone: $tone,
                ctaUrl: $this->dispatcher->clientProjectUrl($project, 'payments'),
                payloadBuilder: fn (string $locale): array => $buildPayload($locale, true),
            );
        }

        if ($outcome === 'settled') {
            // Automatic webhook settlement notifies the financial team (excluding Developers).
            $this->dispatcher->dispatchToUsers(
                recipients: $this->dispatcher->financialTeamRecipients($project),
                eventCode: ClientNotifier::EVENT_PAYMENT_VERIFIED_OR_REJECTED,
                surface: 'admin',
                actor: $actor,
                project: $project,
                tone: 'success',
                ctaUrl: $this->dispatcher->adminProjectUrl($project, 'payments'),
                payloadBuilder: fn (string $locale): array => $buildPayload($locale, false),
            );
        } elseif ($actor instanceof User) {
            // Collaborator Admin manual verify/reject/refund sends CC to Lead PIC (only if Lead PIC has financial access).
            $this->dispatcher->ccLeadOnCollaboratorAction(
                project: $project,
                actor: $actor,
                eventCode: ClientNotifier::EVENT_PAYMENT_VERIFIED_OR_REJECTED,
                tone: $tone,
                tab: 'payments',
                requireFinancialPermission: true,
                payloadBuilder: fn (string $locale): array => $buildPayload($locale, false),
            );
        }
    }
}
