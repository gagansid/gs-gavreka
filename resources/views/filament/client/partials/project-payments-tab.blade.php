@php
    use App\Models\ClientPaymentSubmission;
    use App\Support\Money;

    $record = $d['record'];
    $summary = $d['paymentSummary'];
    $terms = $d['paymentTerms'];
    $currency = $record->currency;
@endphp

<div class="gv-stack">
    {{-- 4 Buyer Financial Summary Cards --}}
    <div class="gv-kpis">
        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('client.kpi_project_active_value') }}</span>
            <strong class="gv-kpi-value">{{ Money::format($summary['active_total'], $currency) }}</strong>
            <span class="gv-kpi-meta">{{ $record->code }}</span>
        </div>

        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('client.kpi_paid_total') }}</span>
            <strong class="gv-kpi-value">{{ Money::format($summary['production_paid_total'], $currency) }}</strong>
            <span class="gv-kpi-meta">
                @if ($summary['sandbox_paid_total'] > 0)
                    {{ __('client.kpi_sandbox_paid_separate', ['amount' => Money::format($summary['sandbox_paid_total'], $currency)]) }}
                @else
                    {{ __('client.kpi_buyer_paid_meta') }}
                @endif
            </span>
        </div>

        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('client.kpi_pending_verification') }}</span>
            <strong class="gv-kpi-value">{{ Money::format($summary['pending_verification_total'], $currency) }}</strong>
            <span class="gv-kpi-meta">{{ __('client.kpi_pending_verification_meta') }}</span>
        </div>

        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('client.kpi_remaining_balance') }}</span>
            <strong class="gv-kpi-value">{{ Money::format($summary['remaining_total'], $currency) }}</strong>
            <span class="gv-kpi-meta">{{ __('client.kpi_remaining_buyer_meta') }}</span>
        </div>
    </div>

    {{-- Terms & Invoices List --}}
    <section class="gv-card">
        <header class="gv-card-header">
            <x-filament::icon icon="heroicon-o-banknotes" class="gv-card-icon" />
            <div>
                <h2>{{ __('client.buyer_tab_payments') }}</h2>
                <p>{{ __('client.buyer_payments_tab_desc') }}</p>
            </div>
        </header>
        <div class="gv-card-body gv-stack">
            @forelse ($terms as $term)
                @php
                    $latestSubmission = $term->submissions->first();
                    $latestTx = $term->transactions->first();
                    $isRejected = $term->statusCode() === 'rejected';
                    $hasPendingTxUrl = ! $term->isPaid()
                        && $latestTx
                        && $latestTx->status === 'pending'
                        && filled($latestTx->checkout_url)
                        && ($latestTx->expires_at === null || $latestTx->expires_at->isFuture());
                @endphp
                <article class="gv-payment-term-card">
                    <div class="gv-payment-term-head">
                        <div class="gv-payment-term-title">
                            <div class="gv-milestone-badges">
                                <span class="gv-code-pill">{{ $term->invoice_number }}</span>
                                <x-ui.badge
                                    :label="$term->status?->label ?? '—'"
                                    :tone="$term->status?->color ?? 'gray'"
                                />
                                @if ($term->isSandboxPaid() || ($latestTx && $latestTx->isSandbox()))
                                    <x-ui.badge label="[SANDBOX]" tone="warning" icon="heroicon-o-beaker" />
                                @endif
                            </div>
                            <h3>{{ $term->title }}</h3>
                            @if (filled($term->description))
                                <p class="gv-milestone-desc">{{ $term->description }}</p>
                            @endif
                        </div>
                        <div class="gv-payment-term-amount">
                            <strong>{{ Money::format((int) $term->amount, $term->currency) }}</strong>
                            @if ($term->percentage !== null)
                                <small>{{ number_format((float) $term->percentage, 2) }}%</small>
                            @endif
                        </div>
                    </div>

                    <div class="gv-milestone-meta">
                        <span>{{ __('client.issued_at') }}: <strong>{{ $term->issued_at?->timezone($d['zone'])->translatedFormat($d['dateFormat']) ?? '—' }}</strong></span>
                        @if ($term->due_date)
                            <span>·</span>
                            <span>{{ __('client.due_date') }}: <strong>{{ $term->due_date->translatedFormat($d['dateFormat']) }}</strong></span>
                        @endif
                        @if ($term->paid_at)
                            <span>·</span>
                            <span>{{ __('client.paid_at') }}: <strong>{{ $term->paid_at->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}</strong></span>
                        @endif
                        @if (filled($term->receipt_number))
                            <span>·</span>
                            <span>{{ __('client.receipt_number') }}: <strong>{{ $term->receipt_number }}</strong></span>
                        @endif
                    </div>

                    @if ($isRejected && $latestSubmission && filled($latestSubmission->rejection_reason))
                        <div class="gv-notice gv-notice-danger" role="alert">
                            <x-filament::icon icon="heroicon-o-exclamation-circle" class="gv-notice-icon" />
                            <div>
                                <strong>{{ __('client.payment_proof_rejected_title') }}</strong>
                                <p>{{ $latestSubmission->rejection_reason }}</p>
                            </div>
                        </div>
                    @endif

                    @if ($term->isPendingVerification())
                        <div class="gv-notice gv-notice-info" role="status">
                            <x-filament::icon icon="heroicon-o-clock" class="gv-notice-icon" />
                            <div>
                                <strong>{{ __('client.payment_pending_verification_title') }}</strong>
                                <p>{{ __('client.payment_pending_verification_body') }}</p>
                            </div>
                        </div>
                    @endif

                    <div class="gv-payment-term-actions">
                        @if ($term->isPayable())
                            <x-filament::button
                                wire:click="mountAction('payNow', { term: '{{ $term->id }}' })"
                                size="sm"
                                color="primary"
                                icon="heroicon-o-credit-card"
                            >
                                {{ $isRejected ? __('client.reupload_or_pay_btn') : __('client.pay_now_btn') }}
                            </x-filament::button>
                            @if ($hasPendingTxUrl)
                                <x-filament::button
                                    tag="a"
                                    :href="$latestTx->checkout_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    size="sm"
                                    color="gray"
                                    outlined
                                    icon="heroicon-o-arrow-top-right-on-square"
                                >
                                    {{ __('client.resume_checkout_btn') }}
                                </x-filament::button>
                            @endif
                        @endif

                        <x-filament::button
                            tag="a"
                            :href="route('client.payments.invoice', ['term' => $term->id])"
                            target="_blank"
                            rel="noopener noreferrer"
                            size="sm"
                            color="gray"
                            outlined
                            icon="heroicon-o-printer"
                        >
                            {{ __('client.print_invoice') }}
                        </x-filament::button>

                        @if (in_array($term->statusCode(), ['paid', 'refunded'], true) && filled($term->receipt_number))
                            <x-filament::button
                                tag="a"
                                :href="route('client.payments.receipt', ['term' => $term->id])"
                                target="_blank"
                                rel="noopener noreferrer"
                                size="sm"
                                color="success"
                                outlined
                                icon="heroicon-o-document-check"
                            >
                                {{ __('client.print_receipt') }}
                            </x-filament::button>
                        @endif
                    </div>

                    {{-- Manual Proof Submission History for this Term --}}
                    @if ($term->submissions->isNotEmpty())
                        <div class="gv-submission-history">
                            <span class="gv-submission-history-label">{{ __('client.manual_submissions_history') }}</span>
                            @foreach ($term->submissions as $sub)
                                @php
                                    $subTone = match ($sub->review_status) {
                                        ClientPaymentSubmission::STATUS_APPROVED => 'success',
                                        ClientPaymentSubmission::STATUS_REJECTED => 'danger',
                                        default => 'warning',
                                    };
                                @endphp
                                <div class="gv-submission-row">
                                    <div class="gv-submission-row-main">
                                        <x-ui.badge :label="__('client.submission_status_'.$sub->review_status)" :tone="$subTone" />
                                        <strong>{{ Money::format((int) $sub->transfer_amount, $term->currency) }}</strong>
                                        <span>{{ $sub->sender_bank_name }} · {{ $sub->sender_account_name }}</span>
                                        <small>{{ $sub->transfer_date?->translatedFormat($d['dateFormat']) }}</small>
                                    </div>
                                    @if ($sub->attachments->isNotEmpty())
                                        <div class="gv-inline-actions">
                                            @foreach ($sub->attachments as $att)
                                                <a
                                                    href="{{ $att->urlForPanel('client', false) }}"
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="gv-card-link"
                                                >
                                                    {{ $att->original_name }}
                                                </a>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </article>
            @empty
                <div class="gv-empty"><p>{{ __('client.buyer_placeholder_payments') }}</p></div>
            @endforelse
        </div>
    </section>
</div>
