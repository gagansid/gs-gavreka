<?php

namespace App\Services;

use App\Models\ClientMilestone;
use App\Models\ClientNotificationLog;
use App\Models\ClientPaymentStatus;
use App\Models\ClientPaymentSubmission;
use App\Models\ClientPaymentTerm;
use App\Models\ClientPaymentTransaction;
use App\Models\ClientPaymentWebhookLog;
use App\Models\ClientProject;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Services\Payments\PaymentGatewayRegistry;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Coordinates installment terms, multi-gateway online checkout, cryptographic webhook verification,
 * manual bank transfer proof review, refunds, and connection tests.
 */
class ClientPaymentService
{
    public const MANUAL_REMINDER_COOLDOWN_MINUTES = 60;

    public function __construct(
        private SiteSettings $settings,
        private PaymentGatewayRegistry $registry,
        private ClientAttachmentService $attachments,
    ) {}

    public function generateInvoiceNumber(?int $year = null): string
    {
        $rawPrefix = strtoupper(trim((string) $this->settings->get('client_invoice_prefix', 'INV/GVR')));
        $prefix = preg_replace('/[^A-Z0-9\/_-]+/', '', $rawPrefix) ?: 'INV/GVR';
        $prefix = substr($prefix, 0, 24);
        $year ??= (int) now('UTC')->format('Y');

        return $this->nextSequenceNumber('invoice_number', $prefix.'/'.$year.'/');
    }

    public function generateReceiptNumber(bool $isSandbox = false, ?int $year = null): string
    {
        $rawPrefix = strtoupper(trim((string) $this->settings->get('client_receipt_prefix', 'KW/GVR')));
        $prefix = preg_replace('/[^A-Z0-9\/_-]+/', '', $rawPrefix) ?: 'KW/GVR';
        $prefix = substr($prefix, 0, 24);
        $year ??= (int) now('UTC')->format('Y');
        $pattern = $isSandbox ? $prefix.'/'.$year.'/SB-' : $prefix.'/'.$year.'/';

        return $this->nextSequenceNumber('receipt_number', $pattern);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createTerm(ClientProject $project, User $actor, array $data): ClientPaymentTerm
    {
        abort_unless(Gate::forUser($actor)->allows('createForProject', [ClientPaymentTerm::class, $project]), 403);

        $term = DB::transaction(function () use ($project, $data): ClientPaymentTerm {
            $lockedProject = ClientProject::query()
                ->whereKey($project->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            [$validated, $amount, $percentage] = $this->validateTermPayload($lockedProject, $data);

            $existingBilled = $this->activeBilledAmount($lockedProject);
            $activeTotal = max(0, (int) $lockedProject->active_total_amount);

            if ($activeTotal <= 0 || ($existingBilled + $amount) > $activeTotal) {
                $remaining = max(0, $activeTotal - $existingBilled);
                throw ValidationException::withMessages([
                    'amount' => __('client.payment_terms_exceed_project_total', [
                        'remaining' => Money::format($remaining, $lockedProject->currency),
                        'total' => Money::format($activeTotal, $lockedProject->currency),
                    ]),
                ]);
            }

            $unpaidStatusId = ClientPaymentStatus::query()->where('code', 'unpaid')->firstOrFail()->id;

            return ClientPaymentTerm::create([
                'client_project_id' => $lockedProject->id,
                'client_milestone_id' => $validated['client_milestone_id'] ?? null,
                'invoice_number' => $this->generateInvoiceNumber(),
                'title' => trim((string) $validated['title']),
                'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
                'sort_order' => (int) ($validated['sort_order'] ?? ($lockedProject->paymentTerms()->count() + 1)),
                'percentage' => $percentage,
                'amount' => $amount,
                'currency' => Money::normalizeCurrency($lockedProject->currency),
                'issued_at' => now('UTC'),
                'due_date' => filled($validated['due_date'] ?? null) ? Carbon::parse((string) $validated['due_date'])->toDateString() : null,
                'payment_status_id' => $unpaidStatusId,
            ]);
        });

        app(ClientNotifier::class)->notifyInvoiceIssued($term, $actor);

        return $term->fresh(['status', 'project', 'milestone']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateTerm(ClientPaymentTerm $term, User $actor, array $data): ClientPaymentTerm
    {
        abort_unless(Gate::forUser($actor)->allows('update', $term), 403);

        return DB::transaction(function () use ($term, $data): ClientPaymentTerm {
            $lockedTerm = ClientPaymentTerm::query()
                ->whereKey($term->getKey())
                ->lockForUpdate()
                ->with('status')
                ->firstOrFail();

            if ($lockedTerm->isPaid() || $lockedTerm->isRefunded()) {
                throw ValidationException::withMessages(['amount' => __('client.payment_term_paid_locked')]);
            }

            $lockedProject = ClientProject::query()
                ->whereKey($lockedTerm->client_project_id)
                ->lockForUpdate()
                ->firstOrFail();

            [$validated, $amount, $percentage] = $this->validateTermPayload($lockedProject, $data);

            $otherBilled = $this->activeBilledAmount($lockedProject, $lockedTerm->id);
            $activeTotal = max(0, (int) $lockedProject->active_total_amount);

            if ($activeTotal <= 0 || ($otherBilled + $amount) > $activeTotal) {
                $remaining = max(0, $activeTotal - $otherBilled);
                throw ValidationException::withMessages([
                    'amount' => __('client.payment_terms_exceed_project_total', [
                        'remaining' => Money::format($remaining, $lockedProject->currency),
                        'total' => Money::format($activeTotal, $lockedProject->currency),
                    ]),
                ]);
            }

            $lockedTerm->update([
                'client_milestone_id' => $validated['client_milestone_id'] ?? null,
                'title' => trim((string) $validated['title']),
                'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
                'sort_order' => (int) ($validated['sort_order'] ?? $lockedTerm->sort_order),
                'percentage' => $percentage,
                'amount' => $amount,
                'due_date' => filled($validated['due_date'] ?? null) ? Carbon::parse((string) $validated['due_date'])->toDateString() : null,
            ]);

            return $lockedTerm->fresh(['status', 'project', 'milestone']);
        });
    }

    /**
     * Initiates a checkout session with an active payment gateway (online or manual transfer).
     *
     * @return array{
     *   transaction: ?ClientPaymentTransaction,
     *   is_manual: bool,
     *   checkout_url: ?string,
     *   snap_token: ?string,
     *   manual_details: ?array<string, mixed>
     * }
     */
    public function initiateGatewayCheckout(
        ClientPaymentTerm $term,
        PaymentGateway $gateway,
        User $buyer,
    ): array {
        abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $term), 403);

        $term->loadMissing(['status', 'project.buyerProfile.user']);

        if (! $term->isPayable()) {
            throw ValidationException::withMessages([
                'payment_gateway_id' => __('client.payment_term_not_payable'),
            ]);
        }

        if (! $gateway->is_active || $gateway->trashed()) {
            throw ValidationException::withMessages([
                'payment_gateway_id' => __('client.gateway_inactive_error'),
            ]);
        }

        if (! $gateway->supportsCurrency($term->currency)) {
            throw ValidationException::withMessages([
                'payment_gateway_id' => __('client.gateway_currency_unsupported', ['currency' => $term->currency]),
            ]);
        }

        if ($gateway->isManual()) {
            return [
                'transaction' => null,
                'is_manual' => true,
                'checkout_url' => null,
                'snap_token' => null,
                'manual_details' => $gateway->manualTransferDetails(),
            ];
        }

        $mode = $gateway->mode;
        if (! $gateway->hasRequiredCredentialsFor($mode)) {
            throw ValidationException::withMessages([
                'payment_gateway_id' => __('client.gateway_credentials_incomplete'),
            ]);
        }

        $orderId = sprintf(
            'GVR-%s-%s-%s',
            $mode === PaymentGateway::MODE_PRODUCTION ? 'LV' : 'SB',
            now('UTC')->format('YmdHis'),
            strtoupper(Str::random(6)),
        );

        $reusedTx = null;
        $tx = DB::transaction(function () use ($term, $gateway, $buyer, $mode, $orderId, &$reusedTx): ClientPaymentTransaction {
            $lockedTerm = ClientPaymentTerm::query()
                ->whereKey($term->id)
                ->lockForUpdate()
                ->with('status')
                ->firstOrFail();

            if (! $lockedTerm->isPayable()) {
                throw ValidationException::withMessages([
                    'payment_gateway_id' => __('client.payment_term_not_payable'),
                ]);
            }

            $currency = Money::normalizeCurrency($lockedTerm->currency);
            $amount = (int) $lockedTerm->amount;

            // Reuse an existing unexpired pending checkout for the same term/gateway/mode/amount to prevent duplicate charges.
            $existingPending = ClientPaymentTransaction::query()
                ->where('client_payment_term_id', $lockedTerm->id)
                ->where('payment_gateway_id', $gateway->id)
                ->where('mode', $mode)
                ->where('amount', $amount)
                ->where('currency', $currency)
                ->where('status', ClientPaymentTransaction::STATUS_PENDING)
                ->whereNotNull('checkout_url')
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now('UTC')->addMinute()))
                ->latest('created_at')
                ->first();

            if ($existingPending && $this->isTrustedCheckoutUrl($existingPending->checkout_url, $gateway->driver)) {
                $reusedTx = $existingPending;

                return $existingPending;
            }

            return ClientPaymentTransaction::create([
                'client_payment_term_id' => $lockedTerm->id,
                'payment_gateway_id' => $gateway->id,
                'initiated_by' => $buyer->id,
                'order_id' => $orderId,
                'driver' => $gateway->driver,
                'mode' => $mode,
                'amount' => $amount,
                'currency' => $currency,
                'status' => ClientPaymentTransaction::STATUS_PENDING,
            ]);
        });

        if ($reusedTx instanceof ClientPaymentTransaction) {
            return [
                'transaction' => $reusedTx,
                'is_manual' => false,
                'checkout_url' => $reusedTx->checkout_url,
                'snap_token' => $reusedTx->snap_token,
                'manual_details' => null,
            ];
        }

        $driver = $this->registry->driver($gateway->driver);
        $urls = [
            'return_url' => route('payments.return', ['transaction' => $tx->id]),
            'webhook_url' => $gateway->webhookUrl(),
        ];

        try {
            $result = $driver->createCheckout($gateway, $term, $tx, $urls);

            if (filled($result['checkout_url']) && ! $this->isTrustedCheckoutUrl((string) $result['checkout_url'], $gateway->driver)) {
                throw new \RuntimeException('Untrusted checkout URL returned by gateway.');
            }
        } catch (\Throwable $e) {
            $tx->update([
                'status' => ClientPaymentTransaction::STATUS_FAILED,
                'raw_response_summary' => ['error' => mb_substr($e->getMessage(), 0, 240)],
            ]);

            throw ValidationException::withMessages([
                'payment_gateway_id' => __('client.gateway_checkout_failed'),
            ]);
        }

        $tx->update([
            'checkout_url' => $result['checkout_url'],
            'snap_token' => $result['snap_token'],
            'provider_reference' => $result['provider_reference'],
            'expires_at' => $result['expires_at'],
            'raw_response_summary' => $result['summary'],
        ]);

        return [
            'transaction' => $tx->fresh(),
            'is_manual' => false,
            'checkout_url' => $tx->checkout_url,
            'snap_token' => $tx->snap_token,
            'manual_details' => null,
        ];
    }

    /**
     * Server-to-server webhook processor with cryptographic signature validation,
     * strict order_id/amount/currency/mode matching, and idempotent DB locking.
     *
     * @return array{http_status: int, processing_status: string, message: string, log: ClientPaymentWebhookLog}
     */
    public function handleWebhook(PaymentGateway $gateway, Request $request): array
    {
        $driver = $this->registry->driver($gateway->driver);
        $parsed = $driver->verifyAndParseWebhook($gateway, $request);

        if (! $parsed['signature_valid']) {
            $log = $this->recordWebhookLog([
                'payment_gateway_id' => $gateway->id,
                'driver' => $gateway->driver,
                'mode' => null,
                'event_type' => $parsed['event_type'],
                'external_order_id' => $parsed['order_id'],
                'signature_valid' => false,
                'processing_status' => ClientPaymentWebhookLog::STATUS_REJECTED_SIGNATURE,
                'http_status' => 401,
                'sanitized_payload' => $parsed['sanitized_payload'],
                'error_message' => $parsed['error'] ?: 'Invalid webhook signature.',
            ]);

            return [
                'http_status' => 401,
                'processing_status' => ClientPaymentWebhookLog::STATUS_REJECTED_SIGNATURE,
                'message' => 'Invalid signature.',
                'log' => $log,
            ];
        }

        $notifyPaidTerm = null;
        $notifyRefundedTerm = null;
        $refundReason = null;

        $outcome = DB::transaction(function () use ($gateway, $parsed, &$notifyPaidTerm, &$notifyRefundedTerm, &$refundReason): array {
            $orderId = $parsed['order_id'];
            $tx = filled($orderId)
                ? ClientPaymentTransaction::query()
                    ->where('order_id', $orderId)
                    ->lockForUpdate()
                    ->first()
                : null;

            if (! $tx || $tx->payment_gateway_id !== $gateway->id) {
                $log = $this->recordWebhookLog([
                    'payment_gateway_id' => $gateway->id,
                    'driver' => $gateway->driver,
                    'mode' => $parsed['mode'],
                    'event_type' => $parsed['event_type'],
                    'external_order_id' => $orderId,
                    'signature_valid' => true,
                    'processing_status' => ClientPaymentWebhookLog::STATUS_REJECTED_MISMATCH,
                    'http_status' => 422,
                    'sanitized_payload' => $parsed['sanitized_payload'],
                    'error_message' => 'Transaction not found for gateway.',
                ]);

                return [
                    'http_status' => 422,
                    'processing_status' => ClientPaymentWebhookLog::STATUS_REJECTED_MISMATCH,
                    'message' => 'Unknown order_id.',
                    'log' => $log,
                ];
            }

            // Anti-spoofing: mode, amount, and currency MUST match the locked transaction exactly.
            $modeMismatch = $parsed['mode'] === null || $parsed['mode'] !== $tx->mode;
            $amountMismatch = $parsed['amount'] === null || (int) $parsed['amount'] !== (int) $tx->amount;
            $currencyMismatch = strtoupper((string) $parsed['currency']) !== strtoupper((string) $tx->currency);

            if ($modeMismatch || $amountMismatch || $currencyMismatch) {
                $reasons = [];
                if ($modeMismatch) {
                    $reasons[] = "mode mismatch ({$parsed['mode']} vs {$tx->mode})";
                }
                if ($amountMismatch) {
                    $reasons[] = "amount mismatch ({$parsed['amount']} vs {$tx->amount})";
                }
                if ($currencyMismatch) {
                    $reasons[] = "currency mismatch ({$parsed['currency']} vs {$tx->currency})";
                }

                $log = $this->recordWebhookLog([
                    'payment_gateway_id' => $gateway->id,
                    'client_payment_transaction_id' => $tx->id,
                    'driver' => $gateway->driver,
                    'mode' => $parsed['mode'],
                    'event_type' => $parsed['event_type'],
                    'external_order_id' => $orderId,
                    'signature_valid' => true,
                    'processing_status' => ClientPaymentWebhookLog::STATUS_REJECTED_MISMATCH,
                    'http_status' => 422,
                    'sanitized_payload' => $parsed['sanitized_payload'],
                    'error_message' => implode('; ', $reasons),
                ]);

                return [
                    'http_status' => 422,
                    'processing_status' => ClientPaymentWebhookLog::STATUS_REJECTED_MISMATCH,
                    'message' => 'Transaction payload mismatch.',
                    'log' => $log,
                ];
            }

            $term = ClientPaymentTerm::withTrashed()
                ->whereKey($tx->client_payment_term_id)
                ->lockForUpdate()
                ->with('status')
                ->first();

            if (! $term || $term->trashed()) {
                $log = $this->recordWebhookLog([
                    'payment_gateway_id' => $gateway->id,
                    'client_payment_transaction_id' => $tx->id,
                    'driver' => $gateway->driver,
                    'mode' => $parsed['mode'],
                    'event_type' => $parsed['event_type'],
                    'external_order_id' => $orderId,
                    'signature_valid' => true,
                    'processing_status' => ClientPaymentWebhookLog::STATUS_REJECTED_MISMATCH,
                    'http_status' => 422,
                    'sanitized_payload' => $parsed['sanitized_payload'],
                    'error_message' => 'Payment term has been deleted or is no longer available.',
                ]);

                return [
                    'http_status' => 422,
                    'processing_status' => ClientPaymentWebhookLog::STATUS_REJECTED_MISMATCH,
                    'message' => 'Payment term is unavailable.',
                    'log' => $log,
                ];
            }

            // Idempotency: duplicate paid callbacks for the SAME transaction return 200 OK;
            // if a DIFFERENT transaction settles an already-paid term, record it explicitly for finance review.
            if ($parsed['status'] === ClientPaymentTransaction::STATUS_PAID && ($tx->isPaid() || $term->isPaid())) {
                $isSecondarySettlement = ! $tx->isPaid() && $term->isPaid();
                if ($isSecondarySettlement) {
                    $tx->update([
                        'status' => ClientPaymentTransaction::STATUS_PAID,
                        'payment_channel' => $parsed['channel'] ?: $tx->payment_channel,
                        'provider_reference' => $parsed['provider_reference'] ?: $tx->provider_reference,
                        'paid_at' => now('UTC'),
                    ]);

                    Log::channel('operations')->warning('Secondary payment gateway transaction settled an already paid term', [
                        'term_id' => $term->id,
                        'invoice_number' => $term->invoice_number,
                        'transaction_id' => $tx->id,
                        'order_id' => $tx->order_id,
                        'gateway_code' => $gateway->code,
                    ]);
                }

                $log = $this->recordWebhookLog([
                    'payment_gateway_id' => $gateway->id,
                    'client_payment_transaction_id' => $tx->id,
                    'driver' => $gateway->driver,
                    'mode' => $parsed['mode'],
                    'event_type' => $parsed['event_type'],
                    'external_order_id' => $orderId,
                    'signature_valid' => true,
                    'processing_status' => ClientPaymentWebhookLog::STATUS_IGNORED_DUPLICATE,
                    'http_status' => 200,
                    'sanitized_payload' => $parsed['sanitized_payload'],
                    'error_message' => $isSecondarySettlement
                        ? 'Secondary transaction settled an already paid term; manual finance reconciliation required.'
                        : null,
                ]);

                return [
                    'http_status' => 200,
                    'processing_status' => ClientPaymentWebhookLog::STATUS_IGNORED_DUPLICATE,
                    'message' => 'Already settled.',
                    'log' => $log,
                ];
            }

            if ($parsed['status'] === ClientPaymentTransaction::STATUS_REFUNDED) {
                $now = now('UTC');
                $tx->update([
                    'status' => ClientPaymentTransaction::STATUS_REFUNDED,
                    'payment_channel' => $parsed['channel'] ?: $tx->payment_channel,
                    'provider_reference' => $parsed['provider_reference'] ?: $tx->provider_reference,
                ]);

                if ($term->isPaid()) {
                    $refundedStatusId = ClientPaymentStatus::query()->where('code', 'refunded')->firstOrFail()->id;
                    $reason = 'Gateway webhook: '.($parsed['event_type'] ?: 'refund');
                    $term->allowProtectedMutation = true;
                    try {
                        $term->update([
                            'payment_status_id' => $refundedStatusId,
                            'refunded_at' => $now,
                            'refund_reason' => $reason,
                        ]);
                    } finally {
                        $term->allowProtectedMutation = false;
                    }
                    $refundReason = $reason;
                    $notifyRefundedTerm = $term->fresh(['project.status', 'project.assignees', 'project.buyerAccesses.user', 'paymentGateway']);
                }
            } elseif ($parsed['status'] === ClientPaymentTransaction::STATUS_PAID) {
                if ($term->isCancelled() || $term->isRefunded()) {
                    $log = $this->recordWebhookLog([
                        'payment_gateway_id' => $gateway->id,
                        'client_payment_transaction_id' => $tx->id,
                        'driver' => $gateway->driver,
                        'mode' => $parsed['mode'],
                        'event_type' => $parsed['event_type'],
                        'external_order_id' => $orderId,
                        'signature_valid' => true,
                        'processing_status' => ClientPaymentWebhookLog::STATUS_REJECTED_MISMATCH,
                        'http_status' => 422,
                        'sanitized_payload' => $parsed['sanitized_payload'],
                        'error_message' => 'Cannot settle a cancelled or refunded payment term.',
                    ]);

                    return [
                        'http_status' => 422,
                        'processing_status' => ClientPaymentWebhookLog::STATUS_REJECTED_MISMATCH,
                        'message' => 'Term is closed.',
                        'log' => $log,
                    ];
                }

                $now = now('UTC');
                $paidStatusId = ClientPaymentStatus::query()->where('code', 'paid')->firstOrFail()->id;

                $tx->update([
                    'status' => ClientPaymentTransaction::STATUS_PAID,
                    'payment_channel' => $parsed['channel'] ?: $tx->payment_channel,
                    'provider_reference' => $parsed['provider_reference'] ?: $tx->provider_reference,
                    'paid_at' => $now,
                ]);

                $term->update([
                    'payment_status_id' => $paidStatusId,
                    'paid_at' => $now,
                    'paid_mode' => $tx->mode,
                    'payment_gateway_id' => $gateway->id,
                    'receipt_number' => $term->receipt_number ?: $this->generateReceiptNumber($tx->isSandbox()),
                ]);

                // Close any stale pending manual proof submissions once settled via gateway.
                $term->submissions()
                    ->where('review_status', ClientPaymentSubmission::STATUS_PENDING)
                    ->update([
                        'review_status' => ClientPaymentSubmission::STATUS_REJECTED,
                        'reviewed_at' => $now,
                        'rejection_reason' => 'Superseded by online payment gateway settlement.',
                    ]);

                $notifyPaidTerm = $term->fresh(['project.status', 'project.assignees', 'project.buyerAccesses.user', 'paymentGateway']);
            } elseif ($parsed['status'] === 'partial_refund') {
                Log::channel('operations')->warning('Partial refund webhook received; manual finance review required', [
                    'term_id' => $term->id,
                    'invoice_number' => $term->invoice_number,
                    'transaction_id' => $tx->id,
                    'order_id' => $tx->order_id,
                    'gateway_code' => $gateway->code,
                ]);

                $log = $this->recordWebhookLog([
                    'payment_gateway_id' => $gateway->id,
                    'client_payment_transaction_id' => $tx->id,
                    'driver' => $gateway->driver,
                    'mode' => $parsed['mode'],
                    'event_type' => $parsed['event_type'],
                    'external_order_id' => $orderId,
                    'signature_valid' => true,
                    'processing_status' => ClientPaymentWebhookLog::STATUS_PROCESSED,
                    'http_status' => 200,
                    'sanitized_payload' => $parsed['sanitized_payload'],
                    'error_message' => 'Partial refund notification recorded; term remains paid pending manual finance review.',
                ]);

                return [
                    'http_status' => 200,
                    'processing_status' => ClientPaymentWebhookLog::STATUS_PROCESSED,
                    'message' => 'Partial refund logged.',
                    'log' => $log,
                ];
            } elseif (
                in_array($parsed['status'], [
                    ClientPaymentTransaction::STATUS_EXPIRED,
                    ClientPaymentTransaction::STATUS_FAILED,
                    ClientPaymentTransaction::STATUS_CANCELLED,
                ], true)
                && $tx->status === ClientPaymentTransaction::STATUS_PENDING
            ) {
                $tx->update([
                    'status' => $parsed['status'],
                    'payment_channel' => $parsed['channel'] ?: $tx->payment_channel,
                    'provider_reference' => $parsed['provider_reference'] ?: $tx->provider_reference,
                ]);
            } elseif ($parsed['status'] === ClientPaymentTransaction::STATUS_PENDING) {
                $tx->update([
                    'payment_channel' => $parsed['channel'] ?: $tx->payment_channel,
                    'provider_reference' => $parsed['provider_reference'] ?: $tx->provider_reference,
                ]);
            }

            $log = $this->recordWebhookLog([
                'payment_gateway_id' => $gateway->id,
                'client_payment_transaction_id' => $tx->id,
                'driver' => $gateway->driver,
                'mode' => $parsed['mode'],
                'event_type' => $parsed['event_type'],
                'external_order_id' => $orderId,
                'signature_valid' => true,
                'processing_status' => ClientPaymentWebhookLog::STATUS_PROCESSED,
                'http_status' => 200,
                'sanitized_payload' => $parsed['sanitized_payload'],
                'error_message' => null,
            ]);

            return [
                'http_status' => 200,
                'processing_status' => ClientPaymentWebhookLog::STATUS_PROCESSED,
                'message' => 'OK',
                'log' => $log,
            ];
        });

        if ($notifyPaidTerm instanceof ClientPaymentTerm && $notifyPaidTerm->project instanceof ClientProject) {
            app(ClientNotifier::class)->notifyPaymentOutcome($notifyPaidTerm, 'settled');
        }

        if ($notifyRefundedTerm instanceof ClientPaymentTerm && $notifyRefundedTerm->project instanceof ClientProject) {
            app(ClientNotifier::class)->notifyPaymentOutcome($notifyRefundedTerm, 'refunded', null, $refundReason);
        }

        return $outcome;
    }

    public function isTrustedCheckoutUrl(?string $url, string $driver): bool
    {
        if ($url === null || trim($url) === '') {
            return false;
        }

        $parts = parse_url(trim($url));
        if (! is_array($parts) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '') {
            return false;
        }

        $allowedSuffixes = match ($driver) {
            PaymentGateway::DRIVER_MIDTRANS => ['midtrans.com', 'veritrans.co.id'],
            PaymentGateway::DRIVER_XENDIT => ['xendit.co'],
            PaymentGateway::DRIVER_TRIPAY => ['tripay.co.id'],
            PaymentGateway::DRIVER_DUITKU => ['duitku.com'],
            default => [],
        };

        foreach ($allowedSuffixes as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Buyer submits manual bank transfer proof (stored privately on `client_private`).
     *
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $files
     */
    public function submitManualProof(
        ClientPaymentTerm $term,
        User $buyer,
        array $data,
        array $files,
    ): ClientPaymentSubmission {
        abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $term), 403);

        $zone = (string) $this->settings->get('timezone', 'Asia/Jakarta');
        $todayInZone = Carbon::now($zone)->toDateString();

        $validated = Validator::make($data, [
            'payment_gateway_id' => ['nullable', 'uuid'],
            'transfer_amount' => ['required', 'integer', 'min:1'],
            'transfer_date' => ['required', 'date', 'before_or_equal:'.$todayInZone],
            'sender_bank_name' => ['required', 'string', 'min:2', 'max:120'],
            'sender_account_name' => ['required', 'string', 'min:2', 'max:120'],
            'reference_note' => ['nullable', 'string', 'max:2000'],
        ], [], [
            'transfer_amount' => __('client.transfer_amount'),
            'transfer_date' => __('client.transfer_date'),
            'sender_bank_name' => __('client.sender_bank_name'),
            'sender_account_name' => __('client.sender_account_name'),
            'reference_note' => __('client.reference_note'),
        ])->validate();

        $validFiles = array_values(array_filter($files, fn (mixed $f): bool => $f instanceof UploadedFile));
        if ($validFiles === []) {
            throw ValidationException::withMessages([
                'attachments' => __('client.payment_proof_file_required'),
            ]);
        }

        $gateway = null;
        if (filled($validated['payment_gateway_id'] ?? null)) {
            $gateway = PaymentGateway::query()
                ->whereKey($validated['payment_gateway_id'])
                ->where('driver', PaymentGateway::DRIVER_MANUAL)
                ->where('is_active', true)
                ->first();
            if (! $gateway) {
                throw ValidationException::withMessages([
                    'payment_gateway_id' => __('client.gateway_inactive_error'),
                ]);
            }
        }

        [$submission, $project] = DB::transaction(function () use ($term, $buyer, $validated, $validFiles, $gateway): array {
            $lockedTerm = ClientPaymentTerm::query()
                ->whereKey($term->getKey())
                ->lockForUpdate()
                ->with(['status', 'project'])
                ->firstOrFail();

            if (! $lockedTerm->isPayable()) {
                throw ValidationException::withMessages([
                    'transfer_amount' => __('client.payment_term_not_payable'),
                ]);
            }

            /** @var ClientProject $project */
            $project = $lockedTerm->project;

            $submission = ClientPaymentSubmission::create([
                'client_payment_term_id' => $lockedTerm->id,
                'payment_gateway_id' => $gateway?->id,
                'submitted_by' => $buyer->id,
                'transfer_amount' => (int) $validated['transfer_amount'],
                'transfer_date' => Carbon::parse((string) $validated['transfer_date'])->toDateString(),
                'sender_bank_name' => trim((string) $validated['sender_bank_name']),
                'sender_account_name' => trim((string) $validated['sender_account_name']),
                'reference_note' => filled($validated['reference_note'] ?? null) ? trim((string) $validated['reference_note']) : null,
                'review_status' => ClientPaymentSubmission::STATUS_PENDING,
            ]);

            $submission->setRelation('term', $lockedTerm);

            foreach ($validFiles as $file) {
                $this->attachments->store($file, $project, $submission, $buyer, isInternal: false);
            }

            $pendingStatusId = ClientPaymentStatus::query()->where('code', 'pending_verification')->firstOrFail()->id;
            $lockedTerm->update([
                'payment_status_id' => $pendingStatusId,
                'payment_gateway_id' => $gateway?->id ?? $lockedTerm->payment_gateway_id,
            ]);

            return [$submission->fresh(['attachments', 'term']), $project];
        });

        app(ClientNotifier::class)->notifyPaymentProofSubmitted($term->fresh(['project.assignees']), $submission, $buyer);

        return $submission;
    }

    public function verifyManualProof(ClientPaymentSubmission $submission, User $actor): ClientPaymentTerm
    {
        $submission->loadMissing('term.project');
        /** @var ClientPaymentTerm $term */
        $term = $submission->term;
        abort_unless(Gate::forUser($actor)->allows('verify', $term), 403);

        $settled = DB::transaction(function () use ($submission, $actor): ClientPaymentTerm {
            $lockedSubmission = ClientPaymentSubmission::query()
                ->whereKey($submission->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedSubmission->isPending()) {
                throw ValidationException::withMessages([
                    'submission' => __('client.submission_already_reviewed'),
                ]);
            }

            $lockedTerm = ClientPaymentTerm::query()
                ->whereKey($lockedSubmission->client_payment_term_id)
                ->lockForUpdate()
                ->with('status')
                ->firstOrFail();

            if ($lockedTerm->isPaid() || $lockedTerm->isCancelled() || $lockedTerm->isRefunded()) {
                throw ValidationException::withMessages([
                    'submission' => $lockedTerm->isPaid()
                        ? __('client.payment_term_already_paid')
                        : __('client.payment_term_not_payable'),
                ]);
            }

            $now = now('UTC');
            $paidStatusId = ClientPaymentStatus::query()->where('code', 'paid')->firstOrFail()->id;

            $lockedSubmission->update([
                'review_status' => ClientPaymentSubmission::STATUS_APPROVED,
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
                'rejection_reason' => null,
            ]);

            $lockedTerm->update([
                'payment_status_id' => $paidStatusId,
                'paid_at' => $now,
                'paid_mode' => ClientPaymentTerm::PAID_MODE_MANUAL,
                'verified_by' => $actor->id,
                'payment_gateway_id' => $lockedSubmission->payment_gateway_id ?? $lockedTerm->payment_gateway_id,
                'receipt_number' => $lockedTerm->receipt_number ?: $this->generateReceiptNumber(false),
            ]);

            return $lockedTerm->fresh(['status', 'project.buyerAccesses.user', 'verifier']);
        });

        if ($settled->project instanceof ClientProject) {
            app(ClientNotifier::class)->notifyPaymentOutcome($settled, 'verified', $actor);
        }

        return $settled;
    }

    public function rejectManualProof(
        ClientPaymentSubmission $submission,
        User $actor,
        string $reason,
    ): ClientPaymentSubmission {
        $submission->loadMissing('term.project');
        /** @var ClientPaymentTerm $term */
        $term = $submission->term;
        abort_unless(Gate::forUser($actor)->allows('verify', $term), 403);

        $cleanReason = trim($reason);
        Validator::make(['rejection_reason' => $cleanReason], [
            'rejection_reason' => ['required', 'string', 'min:3', 'max:2000'],
        ], [], ['rejection_reason' => __('client.rejection_reason')])->validate();

        [$rejected, $project] = DB::transaction(function () use ($submission, $actor, $cleanReason): array {
            $lockedSubmission = ClientPaymentSubmission::query()
                ->whereKey($submission->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $lockedSubmission->isPending()) {
                throw ValidationException::withMessages([
                    'rejection_reason' => __('client.submission_already_reviewed'),
                ]);
            }

            $lockedTerm = ClientPaymentTerm::query()
                ->whereKey($lockedSubmission->client_payment_term_id)
                ->lockForUpdate()
                ->with(['status', 'project.buyerAccesses.user'])
                ->firstOrFail();

            if ($lockedTerm->isPaid() || $lockedTerm->isCancelled() || $lockedTerm->isRefunded()) {
                throw ValidationException::withMessages([
                    'rejection_reason' => $lockedTerm->isPaid()
                        ? __('client.payment_term_already_paid')
                        : __('client.payment_term_not_payable'),
                ]);
            }

            $rejectedStatusId = ClientPaymentStatus::query()->where('code', 'rejected')->firstOrFail()->id;

            $lockedSubmission->update([
                'review_status' => ClientPaymentSubmission::STATUS_REJECTED,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now('UTC'),
                'rejection_reason' => $cleanReason,
            ]);

            $lockedTerm->update([
                'payment_status_id' => $rejectedStatusId,
            ]);

            return [$lockedSubmission->fresh(['reviewer', 'term']), $lockedTerm->project];
        });

        if ($project instanceof ClientProject) {
            app(ClientNotifier::class)->notifyPaymentOutcome($term->fresh(['project.assignees', 'project.buyerAccesses.user']), 'rejected', $actor, $cleanReason);
        }

        return $rejected;
    }

    public function refundTerm(ClientPaymentTerm $term, User $actor, string $reason): ClientPaymentTerm
    {
        abort_unless(Gate::forUser($actor)->allows('refund', $term), 403);

        $cleanReason = trim($reason);
        Validator::make(['refund_reason' => $cleanReason], [
            'refund_reason' => ['required', 'string', 'min:3', 'max:2000'],
        ], [], ['refund_reason' => __('client.refund_reason')])->validate();

        $refunded = DB::transaction(function () use ($term, $cleanReason): ClientPaymentTerm {
            $lockedTerm = ClientPaymentTerm::query()
                ->whereKey($term->getKey())
                ->lockForUpdate()
                ->with(['status', 'project.buyerAccesses.user'])
                ->firstOrFail();

            if (! $lockedTerm->isPaid()) {
                throw ValidationException::withMessages([
                    'refund_reason' => __('client.payment_term_not_paid_for_refund'),
                ]);
            }

            $refundedStatusId = ClientPaymentStatus::query()->where('code', 'refunded')->firstOrFail()->id;
            $lockedTerm->allowProtectedMutation = true;
            $lockedTerm->update([
                'payment_status_id' => $refundedStatusId,
                'refunded_at' => now('UTC'),
                'refund_reason' => $cleanReason,
            ]);
            $lockedTerm->allowProtectedMutation = false;

            $lockedTerm->transactions()
                ->where('status', ClientPaymentTransaction::STATUS_PAID)
                ->update(['status' => ClientPaymentTransaction::STATUS_REFUNDED]);

            return $lockedTerm->fresh(['status', 'project.buyerAccesses.user']);
        });

        if ($refunded->project instanceof ClientProject) {
            app(ClientNotifier::class)->notifyPaymentOutcome($refunded, 'refunded', $actor, $cleanReason);
        }

        return $refunded;
    }

    /**
     * Dispatches an authorized manual payment reminder to active project buyers with server-side
     * anti-spam cooldown enforcement (60 minutes per term) and explicit audit logging.
     */
    public function sendManualReminder(
        ClientPaymentTerm $term,
        User $actor,
        ?string $customNote = null,
        ?string $senderKey = null,
    ): int {
        $term->loadMissing(['status', 'project.status', 'project.assignees', 'project.buyerAccesses.user']);

        if (! $term->isPayable()) {
            throw ValidationException::withMessages([
                'term' => __('client.payment_reminder_not_payable'),
            ]);
        }

        abort_unless(Gate::forUser($actor)->allows('remind', $term), 403);

        $project = $term->project;
        if (! $project instanceof ClientProject || ! (bool) $project->status?->is_visible_to_buyer) {
            throw ValidationException::withMessages([
                'term' => __('client.payment_reminder_project_hidden'),
            ]);
        }

        $activeBuyerCount = $project->buyerAccesses
            ->filter(fn ($access): bool => $access->isActiveAccess() && $access->user instanceof User && $access->user->is_active && ! $access->user->trashed())
            ->count();

        if ($activeBuyerCount === 0) {
            throw ValidationException::withMessages([
                'term' => __('client.payment_reminder_no_active_buyer'),
            ]);
        }

        $cleanNote = filled($customNote) ? trim((string) $customNote) : null;
        if ($cleanNote !== null && mb_strlen($cleanNote) > 1000) {
            throw ValidationException::withMessages([
                'note' => __('validation.max.string', ['attribute' => __('client.reminder_custom_note'), 'max' => 1000]),
            ]);
        }

        $cutoff = now('UTC')->subMinutes(self::MANUAL_REMINDER_COOLDOWN_MINUTES);
        $recentLog = ClientNotificationLog::query()
            ->where('event', ClientNotifier::EVENT_PAYMENT_DUE_REMINDER)
            ->where('dedupe_key', 'like', 'manual_reminder:'.$term->id.':%')
            ->where('created_at', '>=', $cutoff)
            ->latest('created_at')
            ->first();

        if ($recentLog instanceof ClientNotificationLog && $recentLog->created_at !== null) {
            $elapsed = (int) $recentLog->created_at->diffInMinutes(now('UTC'));
            $remaining = max(1, self::MANUAL_REMINDER_COOLDOWN_MINUTES - $elapsed);

            throw ValidationException::withMessages([
                'term' => __('client.payment_reminder_cooldown', ['minutes' => $remaining]),
            ]);
        }

        $dispatched = app(ClientNotifier::class)->notifyPaymentManualReminder($term, $actor, $cleanNote, $senderKey);

        activity('gavreka')
            ->causedBy($actor)
            ->performedOn($term)
            ->event('payment_reminder_sent')
            ->withProperties([
                'actor_name' => $actor->name,
                'attributes' => [
                    'invoice_number' => $term->invoice_number,
                    'project_code' => $project->code,
                    'recipients_dispatched' => $dispatched,
                    'has_custom_note' => $cleanNote !== null,
                ],
            ])
            ->log('payment_reminder_sent');

        return $dispatched;
    }

    /**
     * Runs connection test against the gateway driver for a specific mode and saves the test result.
     *
     * @return array{ok: bool, message: string, http_status: ?int}
     */
    public function testGatewayConnection(PaymentGateway $gateway, string $mode, User $actor): array
    {
        abort_unless(Gate::forUser($actor)->allows('update', $gateway), 403);

        $normalizedMode = $mode === PaymentGateway::MODE_PRODUCTION
            ? PaymentGateway::MODE_PRODUCTION
            : PaymentGateway::MODE_SANDBOX;

        $driver = $this->registry->driver($gateway->driver);
        $result = $driver->testConnection($gateway, $normalizedMode);

        $gateway->update([
            'last_tested_at' => now('UTC'),
            'last_test_mode' => $normalizedMode,
            'last_test_status' => $result['ok'] ? 'ok' : 'failed',
            'last_test_message' => mb_substr((string) $result['message'], 0, 250),
        ]);

        return $result;
    }

    /**
     * Returns active gateways compatible with a currency (for Buyer checkout picker).
     *
     * @return Collection<int, PaymentGateway>
     */
    public function activeGatewaysForCurrency(string $currency): Collection
    {
        return PaymentGateway::query()
            ->active()
            ->get()
            ->filter(fn (PaymentGateway $gw): bool => $gw->supportsCurrency($currency))
            ->values();
    }

    private function nextSequenceNumber(string $column, string $pattern): string
    {
        return DB::transaction(function () use ($column, $pattern): string {
            $existing = ClientPaymentTerm::withTrashed()
                ->where($column, 'like', $pattern.'%')
                ->lockForUpdate()
                ->pluck($column);

            $maxSeq = 0;
            foreach ($existing as $num) {
                $suffix = substr((string) $num, strlen($pattern));
                if (ctype_digit($suffix)) {
                    $maxSeq = max($maxSeq, (int) $suffix);
                }
            }

            $next = $maxSeq + 1;
            do {
                $candidate = sprintf('%s%04d', $pattern, $next);
                $next++;
            } while (ClientPaymentTerm::withTrashed()->where($column, $candidate)->exists());

            return $candidate;
        });
    }

    private function activeBilledAmount(ClientProject $project, ?string $excludeTermId = null): int
    {
        $excludedStatuses = ClientPaymentStatus::query()
            ->whereIn('code', ['cancelled', 'refunded'])
            ->pluck('id')
            ->all();

        $query = ClientPaymentTerm::query()
            ->where('client_project_id', $project->id);

        if ($excludedStatuses !== []) {
            $query->whereNotIn('payment_status_id', $excludedStatuses);
        }
        if ($excludeTermId !== null) {
            $query->whereKeyNot($excludeTermId);
        }

        return (int) $query->sum('amount');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: int, 2: ?float}
     */
    private function validateTermPayload(ClientProject $project, array $data): array
    {
        $validated = Validator::make($data, [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'client_milestone_id' => ['nullable', 'uuid'],
            'percentage' => ['nullable', 'numeric', 'min:0.01', 'max:100'],
            'amount' => ['nullable', 'integer', 'min:1'],
            'due_date' => ['nullable', 'date'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [], [
            'title' => __('client.term_title'),
            'amount' => __('client.term_amount'),
            'percentage' => __('client.term_percentage'),
            'due_date' => __('client.due_date'),
        ])->validate();

        if (filled($validated['client_milestone_id'] ?? null)) {
            $belongs = ClientMilestone::query()
                ->where('client_project_id', $project->id)
                ->whereKey($validated['client_milestone_id'])
                ->exists();
            if (! $belongs) {
                throw ValidationException::withMessages([
                    'client_milestone_id' => __('client.milestone_invalid_for_project'),
                ]);
            }
        }

        $percentage = filled($validated['percentage'] ?? null) ? round((float) $validated['percentage'], 2) : null;
        $amount = filled($validated['amount'] ?? null) ? (int) $validated['amount'] : 0;

        if ($amount <= 0 && $percentage !== null) {
            $amount = (int) round(((int) $project->active_total_amount) * $percentage / 100);
        }

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => __('client.payment_term_amount_required'),
            ]);
        }

        if ($percentage === null && (int) $project->active_total_amount > 0) {
            $computed = round(($amount / (int) $project->active_total_amount) * 100, 2);
            if ($computed > 0 && $computed <= 100) {
                $percentage = $computed;
            }
        }

        return [$validated, $amount, $percentage];
    }

    /** @param  array<string, mixed>  $attributes */
    private function recordWebhookLog(array $attributes): ClientPaymentWebhookLog
    {
        return ClientPaymentWebhookLog::create(array_merge([
            'received_at' => now('UTC'),
        ], $attributes));
    }
}
