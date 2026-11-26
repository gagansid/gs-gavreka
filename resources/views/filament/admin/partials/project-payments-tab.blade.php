@php
    use App\Models\ClientPaymentSubmission;
    use App\Models\ClientPaymentTerm;
    use App\Support\Money;

    $record = $d['record'];
    $summary = $d['paymentSummary'];
    $terms = $d['paymentTerms'];
    $currency = $record->currency;
@endphp

<div class="gv-stack">
    {{-- 4 Financial Summary KPIs --}}
    <div class="gv-kpis">
        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('client.kpi_project_active_value') }}</span>
            <strong class="gv-kpi-value">{{ Money::format($summary['active_total'], $currency) }}</strong>
            <span class="gv-kpi-meta">{{ __('client.kpi_unbilled_meta', ['amount' => Money::format($summary['unbilled_total'], $currency)]) }}</span>
        </div>

        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('client.kpi_paid_total') }}</span>
            <strong class="gv-kpi-value">{{ Money::format($summary['production_paid_total'], $currency) }}</strong>
            <span class="gv-kpi-meta">
                @if ($summary['sandbox_paid_total'] > 0)
                    {{ __('client.kpi_sandbox_paid_separate', ['amount' => Money::format($summary['sandbox_paid_total'], $currency)]) }}
                @else
                    {{ __('client.kpi_production_revenue_meta') }}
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
            <span class="gv-kpi-meta">{{ __('client.kpi_billed_meta', ['amount' => Money::format($summary['billed_total'], $currency)]) }}</span>
        </div>
    </div>

    {{-- Installment Terms Table --}}
    <section class="gv-card">
        <header class="gv-card-header">
            <x-filament::icon icon="heroicon-o-banknotes" class="gv-card-icon" />
            <div>
                <h2>{{ __('client.tab_payments_terms') }}</h2>
                <p>{{ __('client.project_payments_desc') }}</p>
            </div>
            @if ($d['canCreatePaymentTerm'])
                <x-filament::button
                    wire:click="mountAction('createPaymentTerm')"
                    size="sm"
                    color="primary"
                    icon="heroicon-o-plus"
                >
                    {{ __('client.add_payment_term') }}
                </x-filament::button>
            @endif
        </header>
        <div class="gv-card-body gv-flush">
            <div class="gv-table-scroll">
                <table class="gv-mini-table">
                    <thead>
                        <tr>
                            <th>{{ __('client.invoice_number') }}</th>
                            <th>{{ __('client.term_title') }}</th>
                            <th class="gv-num">{{ __('client.term_amount') }}</th>
                            <th>{{ __('admin.status') }}</th>
                            <th>{{ __('client.payment_mode_label') }}</th>
                            <th>{{ __('client.due_date') }}</th>
                            <th class="gv-num">{{ __('client.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($terms as $term)
                            @php
                                $pendingSubmission = $term->submissions->first(fn (ClientPaymentSubmission $s): bool => $s->isPending());
                                $latestTx = $term->transactions->first();
                                $canEditTerm = ! $record->trashed() && auth()->user()?->can('update', $term);
                                $canDeleteTerm = ! $record->trashed() && auth()->user()?->can('delete', $term);
                                $canVerifyTerm = $pendingSubmission !== null && $d['canVerifyPayments'] && auth()->user()?->can('verify', $term);
                                $canRefundTerm = $d['canRefundPayments'] && auth()->user()?->can('refund', $term);
                            @endphp
                            <tr>
                                <td>
                                    <span class="gv-code-pill">{{ $term->invoice_number }}</span>
                                    @if (filled($term->receipt_number))
                                        <small>{{ __('client.receipt_short') }}: {{ $term->receipt_number }}</small>
                                    @endif
                                </td>
                                <td>
                                    <strong>{{ $term->title }}</strong>
                                    @if ($term->percentage !== null)
                                        <small>{{ number_format((float) $term->percentage, 2) }}%</small>
                                    @endif
                                    @if ($term->milestone)
                                        <small>{{ __('client.milestone') }}: {{ $term->milestone->title }}</small>
                                    @endif
                                </td>
                                <td class="gv-num">
                                    <strong>{{ Money::format((int) $term->amount, $term->currency) }}</strong>
                                </td>
                                <td>
                                    <x-ui.badge
                                        :label="$term->status?->label ?? '—'"
                                        :tone="$term->status?->color ?? 'gray'"
                                    />
                                    @if ($term->paid_at)
                                        <small>{{ $term->paid_at->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}</small>
                                    @endif
                                </td>
                                <td>
                                    @if ($term->paid_mode === ClientPaymentTerm::PAID_MODE_SANDBOX || ($latestTx && $latestTx->isSandbox()))
                                        <x-ui.badge label="[SANDBOX]" tone="warning" icon="heroicon-o-beaker" />
                                    @elseif ($term->paid_mode === ClientPaymentTerm::PAID_MODE_PRODUCTION)
                                        <x-ui.badge :label="__('client.mode_production_short')" tone="success" />
                                    @elseif ($term->paid_mode === ClientPaymentTerm::PAID_MODE_MANUAL)
                                        <x-ui.badge :label="__('client.paid_mode_manual')" tone="info" />
                                    @else
                                        <span class="gv-page-note">—</span>
                                    @endif
                                    @if ($term->paymentGateway)
                                        <small>{{ $term->paymentGateway->label }}</small>
                                    @endif
                                </td>
                                <td>{{ $term->due_date?->translatedFormat($d['dateFormat']) ?? '—' }}</td>
                                <td class="gv-num">
                                    <div class="gv-inline-actions">
                                        @if ($canVerifyTerm)
                                            <x-filament::button
                                                wire:click="mountAction('reviewPaymentProof', { term: '{{ $term->id }}' })"
                                                size="xs"
                                                color="warning"
                                                icon="heroicon-o-check-badge"
                                            >
                                                {{ __('client.review_manual_proof') }}
                                            </x-filament::button>
                                        @endif
                                        <x-filament::button
                                            tag="a"
                                            :href="route('admin.client-payments.invoice', ['term' => $term->id])"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            size="xs"
                                            color="gray"
                                            outlined
                                            icon="heroicon-o-printer"
                                        >
                                            {{ __('client.invoice_short') }}
                                        </x-filament::button>
                                        @if (in_array($term->statusCode(), ['paid', 'refunded'], true) && filled($term->receipt_number))
                                            <x-filament::button
                                                tag="a"
                                                :href="route('admin.client-payments.receipt', ['term' => $term->id])"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                size="xs"
                                                color="success"
                                                outlined
                                                icon="heroicon-o-document-check"
                                            >
                                                {{ __('client.receipt_short') }}
                                            </x-filament::button>
                                        @endif
                                        @if ($canEditTerm)
                                            <x-filament::button
                                                wire:click="mountAction('editPaymentTerm', { term: '{{ $term->id }}' })"
                                                size="xs"
                                                color="gray"
                                                outlined
                                                icon="heroicon-o-pencil-square"
                                            >
                                                {{ __('admin.edit') }}
                                            </x-filament::button>
                                        @endif
                                        @if ($canRefundTerm)
                                            <x-filament::button
                                                wire:click="mountAction('refundPaymentTerm', { term: '{{ $term->id }}' })"
                                                size="xs"
                                                color="danger"
                                                outlined
                                                icon="heroicon-o-arrow-uturn-left"
                                            >
                                                {{ __('client.refund_term_btn') }}
                                            </x-filament::button>
                                        @endif
                                        @if ($canDeleteTerm)
                                            <x-filament::button
                                                wire:click="mountAction('deletePaymentTerm', { term: '{{ $term->id }}' })"
                                                size="xs"
                                                color="danger"
                                                outlined
                                                icon="heroicon-o-trash"
                                            >
                                                {{ __('admin.delete') }}
                                            </x-filament::button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="gv-empty">{{ __('client.no_payment_terms_yet') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    {{-- Recent Gateway Transactions & Manual Submissions History --}}
    @php
        $allTransactions = $terms->flatMap->transactions->sortByDesc('created_at')->take(10);
    @endphp
    @if ($allTransactions->isNotEmpty())
        <section class="gv-card">
            <header class="gv-card-header">
                <x-filament::icon icon="heroicon-o-credit-card" class="gv-card-icon" />
                <div>
                    <h2>{{ __('client.gateway_transactions_heading') }}</h2>
                    <p>{{ __('client.gateway_transactions_desc') }}</p>
                </div>
            </header>
            <div class="gv-card-body gv-flush">
                <div class="gv-table-scroll">
                    <table class="gv-mini-table">
                        <thead>
                            <tr>
                                <th>{{ __('client.order_id') }}</th>
                                <th>{{ __('client.payment_gateway_label') }}</th>
                                <th>{{ __('client.gateway_active_mode') }}</th>
                                <th class="gv-num">{{ __('client.term_amount') }}</th>
                                <th>{{ __('admin.status') }}</th>
                                <th>{{ __('admin.time') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($allTransactions as $tx)
                                @php
                                    $txTone = match ($tx->status) {
                                        'paid' => 'success',
                                        'pending' => 'warning',
                                        'refunded' => 'info',
                                        default => 'danger',
                                    };
                                @endphp
                                <tr>
                                    <td>
                                        <span class="gv-code-pill">{{ $tx->order_id }}</span>
                                        @if (filled($tx->payment_channel))
                                            <small>{{ strtoupper($tx->payment_channel) }}</small>
                                        @endif
                                    </td>
                                    <td>{{ $tx->gateway?->label ?? strtoupper($tx->driver) }}</td>
                                    <td>
                                        @if ($tx->isSandbox())
                                            <x-ui.badge label="[SANDBOX]" tone="warning" />
                                        @else
                                            <x-ui.badge :label="__('client.mode_production_short')" tone="success" />
                                        @endif
                                    </td>
                                    <td class="gv-num">{{ Money::format((int) $tx->amount, $tx->currency) }}</td>
                                    <td><x-ui.badge :label="__('client.tx_status_'.$tx->status)" :tone="$txTone" /></td>
                                    <td>{{ $tx->created_at?->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif
</div>
