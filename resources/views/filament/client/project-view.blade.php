@php
    use App\Models\ClientProjectAddendum;
    use App\Support\Money;

    $d = $this->viewData();
    $record = $d['record'];
    $status = $record->status;
    $tabs = [
        'overview' => ['label' => __('client.tab_overview_estimation'), 'icon' => 'heroicon-o-document-text'],
        'progress' => ['label' => __('client.buyer_tab_progress'), 'icon' => 'heroicon-o-clipboard-document-check'],
        'payments' => ['label' => __('client.buyer_tab_payments'), 'icon' => 'heroicon-o-banknotes'],
        'files' => ['label' => __('client.buyer_tab_files'), 'icon' => 'heroicon-o-folder-arrow-down'],
        'reviews' => ['label' => __('client.tab_reviews'), 'icon' => 'heroicon-o-star'],
    ];
@endphp

<x-filament-panels::page>
    <div class="gv-stack">
        {{-- Action Needed Banner --}}
        @php
            $hasProgressActions = ($d['progressSummary']['awaiting_buyer_check_items'] ?? 0) > 0 || ($d['pendingProgressChecksCount'] ?? 0) > 0;
            $hasPayableTerms = ($d['payableTermsCount'] ?? 0) > 0;
            $needsReview = (bool) ($d['needsBuyerReview'] ?? false);
        @endphp
        @if ($d['hasPendingEstimation'] || $d['proposedAddendums']->isNotEmpty() || $hasProgressActions || $hasPayableTerms || $needsReview)
            <div class="gv-action-banner" role="region" aria-label="{{ __('client.action_needed_widget_title') }}">
                <div class="gv-action-banner-body">
                    <x-filament::icon icon="heroicon-o-bell-alert" class="gv-action-banner-icon" />
                    <div>
                        <strong>{{ __('client.action_needed_banner_title') }}</strong>
                        <p>
                            @if ($d['hasPendingEstimation'] && $d['proposedAddendums']->isNotEmpty())
                                {{ __('client.action_needed_banner_both', ['count' => $d['proposedAddendums']->count()]) }}
                            @elseif ($d['hasPendingEstimation'])
                                {{ __('client.action_needed_estimation_desc') }}
                            @elseif ($d['proposedAddendums']->isNotEmpty())
                                {{ __('client.action_needed_banner_addendums', ['count' => $d['proposedAddendums']->count()]) }}
                            @elseif ($hasPayableTerms)
                                {{ __('client.action_needed_banner_payments', ['count' => $d['payableTermsCount']]) }}
                            @elseif ($hasProgressActions)
                                {{ __('client.action_needed_banner_progress', [
                                    'checklist' => $d['progressSummary']['awaiting_buyer_check_items'],
                                    'updates' => $d['pendingProgressChecksCount'],
                                ]) }}
                            @else
                                {{ __('client.action_needed_banner_review') }}
                            @endif
                        </p>
                    </div>
                </div>
                <div class="gv-action-banner-actions">
                    @if ($d['hasPendingEstimation'])
                        <x-filament::button
                            wire:click="mountAction('approveEstimation')"
                            size="sm"
                            color="primary"
                            icon="heroicon-o-check-circle"
                        >
                            {{ __('client.approve_estimation') }}
                        </x-filament::button>
                        <x-filament::button
                            wire:click="mountAction('requestAdjustment')"
                            size="sm"
                            color="gray"
                            outlined
                            icon="heroicon-o-chat-bubble-bottom-center-text"
                        >
                            {{ __('client.request_estimation_adjustment') }}
                        </x-filament::button>
                    @elseif ($d['proposedAddendums']->isNotEmpty() && $activeTab !== 'overview')
                        <x-filament::button
                            wire:click="setTab('overview')"
                            size="sm"
                            color="primary"
                            icon="heroicon-o-document-plus"
                        >
                            {{ __('client.review_addendum_cta') }}
                        </x-filament::button>
                    @elseif ($hasPayableTerms && $activeTab !== 'payments')
                        <x-filament::button
                            wire:click="setTab('payments')"
                            size="sm"
                            color="primary"
                            icon="heroicon-o-credit-card"
                        >
                            {{ __('client.pay_now_btn') }}
                        </x-filament::button>
                    @elseif ($hasProgressActions && $activeTab !== 'progress')
                        <x-filament::button
                            wire:click="setTab('progress')"
                            size="sm"
                            color="primary"
                            icon="heroicon-o-clipboard-document-check"
                        >
                            {{ __('client.check_progress_cta') }}
                        </x-filament::button>
                    @elseif ($needsReview && $activeTab !== 'reviews')
                        <x-filament::button
                            wire:click="setTab('reviews')"
                            size="sm"
                            color="primary"
                            icon="heroicon-o-star"
                        >
                            {{ __('client.give_review_cta') }}
                        </x-filament::button>
                    @endif
                </div>
            </div>
        @endif

        {{-- Visual Phase Stepper --}}
        <section class="gv-card">
            <div class="gv-card-body gv-stack">
                <div class="gv-stepper-header">
                    <div>
                        <span class="gv-stepper-eyebrow">{{ __('client.project_phase_stepper_label') }}</span>
                        <p class="gv-page-note">{{ $status?->description_text ?? __('client.project_overview_desc') }}</p>
                    </div>
                    <x-ui.badge
                        :label="$status?->label ?? '—'"
                        :tone="$status?->color ?? 'gray'"
                        icon="heroicon-o-flag"
                    />
                </div>

                <ol class="gv-stepper" aria-label="{{ __('client.project_phase_stepper_label') }}">
                    @foreach ($d['stepper'] as $index => $step)
                        <li
                            class="gv-step gv-step-{{ $step['state'] }}"
                            @if ($step['state'] === 'current') aria-current="step" @endif
                        >
                            <span class="gv-step-marker" aria-hidden="true">
                                @if ($step['state'] === 'done')
                                    <x-filament::icon icon="heroicon-o-check" class="gv-step-check" />
                                @else
                                    {{ $index + 1 }}
                                @endif
                            </span>
                            <span class="gv-step-label">{{ $step['label'] }}</span>
                        </li>
                    @endforeach
                </ol>

                @if (in_array($status?->code, ['on_hold', 'cancelled'], true))
                    <div class="gv-notice {{ $status?->code === 'cancelled' ? 'gv-notice-danger' : 'gv-notice-warning' }}" role="status">
                        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="gv-notice-icon" />
                        <div>
                            <strong>{{ $status?->label }}</strong>
                            @if (filled($record->status_reason))
                                <p>{{ $record->status_reason }}</p>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </section>

        {{-- Two-Column Buyer Workspace: Main Tabs + Sidebar Summary & Team Card (K7) --}}
        <div class="gv-buyer-workspace-grid">
            <div class="gv-stack">
                <nav class="gv-workspace-tabs" aria-label="{{ __('client.workspace_tabs_label') }}">
                    @foreach ($tabs as $tabKey => $tabInfo)
                        <button
                            type="button"
                            wire:click="setTab('{{ $tabKey }}')"
                            class="gv-workspace-tab {{ $activeTab === $tabKey ? 'gv-active' : '' }}"
                            aria-current="{{ $activeTab === $tabKey ? 'page' : 'false' }}"
                        >
                            <x-filament::icon :icon="$tabInfo['icon']" class="gv-workspace-tab-icon" />
                            <span>{{ $tabInfo['label'] }}</span>
                        </button>
                    @endforeach
                </nav>

                {{-- TAB 1: Ringkasan & Estimasi --}}
                @if ($activeTab === 'overview')
                    <div class="gv-stack">
                        @if (filled($record->summary) || $d['scopeHtml'])
                            <section class="gv-card">
                                <header class="gv-card-header">
                                    <x-filament::icon icon="heroicon-o-document-text" class="gv-card-icon" />
                                    <div>
                                        <h2>{{ __('client.scope_and_summary_heading') }}</h2>
                                        <p>{{ __('client.scope_and_summary_desc') }}</p>
                                    </div>
                                </header>
                                <div class="gv-card-body gv-stack">
                                    @if (filled($record->summary))
                                        <p class="gv-prose-plain">{{ $record->summary }}</p>
                                    @endif
                                    @if ($d['scopeHtml'])
                                        <div class="gv-markdown-prose">{!! $d['scopeHtml'] !!}</div>
                                    @endif
                                </div>
                            </section>
                        @endif

                        {{-- Estimation & Cost Breakdown Table --}}
                        <section class="gv-card">
                            <header class="gv-card-header">
                                <x-filament::icon icon="heroicon-o-calculator" class="gv-card-icon" />
                                <div>
                                    <h2>{{ __('client.estimation_rab_heading') }}</h2>
                                    <p>{{ __('client.buyer_estimation_desc') }}</p>
                                </div>
                                @if ($record->estimation_approved_at)
                                    <x-ui.badge
                                        :label="__('client.estimation_approved_badge')"
                                        tone="success"
                                        icon="heroicon-o-check-circle"
                                    />
                                @elseif ($d['hasPendingEstimation'])
                                    <x-ui.badge
                                        :label="__('client.action_needed_estimation_badge')"
                                        tone="warning"
                                        icon="heroicon-o-clock"
                                    />
                                @endif
                            </header>
                            <div class="gv-card-body gv-flush">
                                <div class="gv-table-scroll">
                                    <table class="gv-mini-table">
                                        <thead>
                                            <tr>
                                                <th>{{ __('client.item_title') }}</th>
                                                <th class="gv-num">{{ __('client.item_qty') }}</th>
                                                <th class="gv-num">{{ __('client.item_unit_price') }}</th>
                                                <th class="gv-num">{{ __('client.item_subtotal') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($d['items'] as $item)
                                                <tr>
                                                    <td>
                                                        <strong>{{ $item->title }}</strong>
                                                        @if (filled($item->description))
                                                            <small>{{ $item->description }}</small>
                                                        @endif
                                                    </td>
                                                    <td class="gv-num">
                                                        {{ rtrim(rtrim(number_format((float) $item->quantity, 2, '.', ''), '0'), '.') }}
                                                        @if (filled($item->unit))
                                                            {{ $item->unit }}
                                                        @endif
                                                    </td>
                                                    <td class="gv-num">{{ Money::format((int) $item->unit_price, $record->currency) }}</td>
                                                    <td class="gv-num">{{ Money::format((int) $item->subtotal, $record->currency) }}</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="4" class="gv-empty">{{ __('client.buyer_estimation_lump_sum') }}</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                        <tfoot>
                                            @if ($d['items']->isNotEmpty())
                                                <tr>
                                                    <td colspan="3" class="gv-num">{{ __('client.subtotal_items') }}</td>
                                                    <td class="gv-num">{{ Money::format($d['subtotalItems'], $record->currency) }}</td>
                                                </tr>
                                                @if ($d['discountAmount'] > 0)
                                                    <tr>
                                                        <td colspan="3" class="gv-num">{{ __('client.discount_amount') }}</td>
                                                        <td class="gv-num">{{ Money::format(-$d['discountAmount'], $record->currency) }}</td>
                                                    </tr>
                                                @endif
                                                @if ((float) $record->tax_percent > 0)
                                                    @php
                                                        $taxPct = rtrim(rtrim(number_format((float) $record->tax_percent, 2, '.', ''), '0'), '.');
                                                        $isTaxInclusive = ($d['taxMode'] ?? Money::TAX_MODE_EXCLUDE) === Money::TAX_MODE_INCLUDE;
                                                    @endphp
                                                    @if ($isTaxInclusive)
                                                        <tr>
                                                            <td colspan="3" class="gv-num">{{ __('client.taxable_base') }}</td>
                                                            <td class="gv-num">{{ Money::format($d['taxableBase'], $record->currency) }}</td>
                                                        </tr>
                                                    @endif
                                                    <tr>
                                                        <td colspan="3" class="gv-num">{{ $isTaxInclusive ? __('client.tax_label_include', ['percent' => $taxPct]) : __('client.tax_label_exclude', ['percent' => $taxPct]) }}</td>
                                                        <td class="gv-num">{{ Money::format($d['taxAmount'], $record->currency) }}</td>
                                                    </tr>
                                                @endif
                                            @endif
                                            <tr>
                                                <td colspan="3" class="gv-num"><strong>{{ __('client.initial_amount') }}</strong></td>
                                                <td class="gv-num"><strong>{{ Money::format((int) $record->initial_amount, $record->currency) }}</strong></td>
                                            </tr>
                                            @if ($d['approvedAddendums'] !== 0)
                                                <tr>
                                                    <td colspan="3" class="gv-num">{{ __('client.approved_addendums') }}</td>
                                                    <td class="gv-num">{{ Money::format($d['approvedAddendums'], $record->currency, signed: true) }}</td>
                                                </tr>
                                            @endif
                                            <tr class="gv-table-total-row">
                                                <td colspan="3" class="gv-num"><strong>{{ __('client.active_total_amount') }}</strong></td>
                                                <td class="gv-num"><strong>{{ Money::format((int) $record->active_total_amount, $record->currency) }}</strong></td>
                                            </tr>
                                        </tfoot>
                                    </table>
                                </div>

                                @include('filament.shared.estimation-adjustment-history', [
                                    'd' => $d,
                                    'canReply' => false,
                                ])

                                @if ($d['hasPendingEstimation'])
                                    <div class="gv-card-footer-bar">
                                        <div class="gv-card-footer-copy">
                                            @if (filled($record->estimation_adjustment_note))
                                                <strong>{{ __('client.buyer_adjustment_sent_title') }}</strong>
                                                <p>{{ $record->estimation_adjustment_note }}</p>
                                            @elseif ($d['latestAdminEstimationReply'])
                                                <strong>{{ __('client.estimation_team_replied_title') }}</strong>
                                                <p>{{ $d['latestAdminEstimationReply']->body }}</p>
                                            @else
                                                <strong>{{ __('client.estimation_decision_prompt_title') }}</strong>
                                                <p>{{ __('client.estimation_decision_prompt_desc') }}</p>
                                            @endif
                                        </div>
                                        <div class="gv-inline-actions">
                                            <x-filament::button
                                                wire:click="mountAction('requestAdjustment')"
                                                size="sm"
                                                color="gray"
                                                outlined
                                                icon="heroicon-o-chat-bubble-bottom-center-text"
                                            >
                                                {{ __('client.request_estimation_adjustment') }}
                                            </x-filament::button>
                                            <x-filament::button
                                                wire:click="mountAction('approveEstimation')"
                                                size="sm"
                                                color="primary"
                                                icon="heroicon-o-check-circle"
                                            >
                                                {{ __('client.approve_estimation') }}
                                            </x-filament::button>
                                        </div>
                                    </div>
                                @elseif ($record->estimation_approved_at)
                                    <div class="gv-card-footer-bar gv-card-footer-success">
                                        <div class="gv-card-footer-copy">
                                            <strong>{{ __('client.estimation_approved_badge') }}</strong>
                                            <p>
                                                {{ $record->estimation_approved_at->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}
                                                @if ($record->estimationApprover)
                                                    · {{ $record->estimationApprover->name }}
                                                @endif
                                            </p>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </section>

                        {{-- Addendums Section --}}
                        @if ($d['addendums']->isNotEmpty())
                            <section class="gv-card">
                                <header class="gv-card-header">
                                    <x-filament::icon icon="heroicon-o-document-plus" class="gv-card-icon" />
                                    <div>
                                        <h2>{{ __('client.addendums_heading') }}</h2>
                                        <p>{{ __('client.buyer_addendums_desc') }}</p>
                                    </div>
                                </header>
                                <div class="gv-card-body gv-stack">
                                    @foreach ($d['addendums'] as $addendum)
                                        @php
                                            $addTone = match ($addendum->status) {
                                                ClientProjectAddendum::STATUS_APPROVED => 'success',
                                                ClientProjectAddendum::STATUS_REJECTED => 'danger',
                                                default => 'warning',
                                            };
                                        @endphp
                                        <article class="gv-addendum-item">
                                            <div class="gv-addendum-head">
                                                <div>
                                                    <h3>{{ $addendum->title }}</h3>
                                                    <p>{{ $addendum->description }}</p>
                                                </div>
                                                <x-ui.badge
                                                    :label="__('client.addendum_status.'.$addendum->status)"
                                                    :tone="$addTone"
                                                />
                                            </div>
                                            <div class="gv-addendum-meta">
                                                <span>
                                                    <small>{{ __('client.amount_delta') }}</small>
                                                    <strong>{{ Money::format((int) $addendum->amount_delta, $record->currency, signed: true) }}</strong>
                                                </span>
                                                <span>
                                                    <small>{{ __('client.days_delta') }}</small>
                                                    <strong>
                                                        @if ($addendum->days_delta !== 0)
                                                            {{ $addendum->days_delta > 0 ? '+' : '' }}{{ $addendum->days_delta }} {{ __('client.days_unit') }}
                                                        @else
                                                            —
                                                        @endif
                                                    </strong>
                                                </span>
                                                @if ($addendum->decided_at)
                                                    <span>
                                                        <small>{{ __('client.decision_info') }}</small>
                                                        <strong>
                                                            {{ $addendum->decided_at->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}
                                                            @if (filled($addendum->decision_note))
                                                                — {{ $addendum->decision_note }}
                                                            @endif
                                                        </strong>
                                                    </span>
                                                @endif
                                            </div>
                                            @if ($addendum->isProposed())
                                                <div class="gv-addendum-actions">
                                                    <x-filament::button
                                                        wire:click="mountAction('rejectAddendum', { addendum: '{{ $addendum->id }}' })"
                                                        size="sm"
                                                        color="danger"
                                                        outlined
                                                        icon="heroicon-o-x-circle"
                                                    >
                                                        {{ __('client.reject_addendum') }}
                                                    </x-filament::button>
                                                    <x-filament::button
                                                        wire:click="mountAction('approveAddendum', { addendum: '{{ $addendum->id }}' })"
                                                        size="sm"
                                                        color="primary"
                                                        icon="heroicon-o-check-circle"
                                                    >
                                                        {{ __('client.approve_addendum') }}
                                                    </x-filament::button>
                                                </div>
                                            @endif
                                        </article>
                                    @endforeach
                                </div>
                            </section>
                        @endif
                    </div>
                @endif

                {{-- TAB 2: Progres & Check Progres --}}
                @if ($activeTab === 'progress')
                    @include('filament.client.partials.project-progress-tab', ['d' => $d])
                @endif

                {{-- TAB 3: Pembayaran & Invoice --}}
                @if ($activeTab === 'payments')
                    @include('filament.client.partials.project-payments-tab', ['d' => $d])
                @endif

                {{-- TAB 4: Berkas & Deliverable --}}
                @if ($activeTab === 'files')
                    @include('filament.client.partials.project-files-tab', ['d' => $d])
                @endif

                {{-- TAB 5: Review & Penilaian --}}
                @if ($activeTab === 'reviews')
                    @include('filament.client.partials.project-reviews-tab', ['d' => $d])
                @endif
            </div>

            {{-- Sidebar: Project Summary + "Tim Proyek Anda" Card (K7) --}}
            <aside class="gv-stack">
                <section class="gv-card">
                    <header class="gv-card-header">
                        <x-filament::icon icon="heroicon-o-information-circle" class="gv-card-icon" />
                        <div>
                            <h2>{{ __('client.project_summary_card_title') }}</h2>
                        </div>
                    </header>
                    <div class="gv-card-body">
                        <dl class="gv-security-facts">
                            <div>
                                <dt>{{ __('client.project_code') }}</dt>
                                <dd><span class="gv-code-pill">{{ $record->code }}</span></dd>
                            </div>
                            <div>
                                <dt>{{ __('admin.status') }}</dt>
                                <dd><x-ui.badge :label="$status?->label ?? '—'" :tone="$status?->color ?? 'gray'" /></dd>
                            </div>
                            <div>
                                <dt>{{ __('client.progress_label') }}</dt>
                                <dd>{{ $d['progressSummary']['percent'] }}% ({{ $d['progressSummary']['completed_items'] }}/{{ $d['progressSummary']['total_items'] }})</dd>
                            </div>
                            <div>
                                <dt>{{ __('client.active_total_amount') }}</dt>
                                <dd>{{ Money::format((int) $record->active_total_amount, $record->currency) }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('client.estimated_start_date') }}</dt>
                                <dd>{{ $record->estimated_start_date?->translatedFormat($d['dateFormat']) ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('client.estimated_end_date') }}</dt>
                                <dd>{{ $record->estimated_end_date?->translatedFormat($d['dateFormat']) ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('client.revision_quota') }}</dt>
                                <dd>
                                    {{ $record->revision_count }}
                                    @if ($record->revision_limit !== null)
                                        / {{ $record->revision_limit }}
                                    @else
                                        ({{ __('client.unlimited_placeholder') }})
                                    @endif
                                </dd>
                            </div>
                        </dl>
                    </div>
                </section>

                {{-- K7: "Tim Proyek Anda" Card --}}
                <section class="gv-card">
                    <header class="gv-card-header">
                        <x-filament::icon icon="heroicon-o-user-group" class="gv-card-icon" />
                        <div>
                            <h2>{{ __('client.your_project_team') }}</h2>
                            <p>{{ __('client.your_project_team_desc') }}</p>
                        </div>
                    </header>
                    <div class="gv-card-body">
                        @if ($d['assignees']->isEmpty())
                            <p class="gv-page-note">{{ __('client.no_assignees_yet') }}</p>
                        @else
                            <ul class="gv-team-list">
                                @foreach ($d['assignees'] as $member)
                                    @php
                                        $initials = collect(explode(' ', trim($member->name)))
                                            ->filter()
                                            ->take(2)
                                            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
                                            ->join('');
                                    @endphp
                                    <li>
                                        @if ($member->getFilamentAvatarUrl())
                                            <img src="{{ $member->getFilamentAvatarUrl() }}" alt="" class="gv-team-avatar" />
                                        @else
                                            <span class="gv-team-avatar gv-team-avatar-fallback" aria-hidden="true">{{ $initials ?: 'G' }}</span>
                                        @endif
                                        <div class="gv-team-info">
                                            <strong>{{ $member->name }}</strong>
                                            <div class="gv-team-badges">
                                                @if ($member->pivot?->is_primary)
                                                    <x-ui.badge :label="__('client.lead_pic')" tone="primary" />
                                                @endif
                                                @if (filled($member->pivot?->project_role_label))
                                                    <x-ui.badge :label="$member->pivot->project_role_label" tone="gray" />
                                                @elseif (! $member->pivot?->is_primary)
                                                    <x-ui.badge :label="__('client.team_member_default_role')" tone="gray" />
                                                @endif
                                            </div>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </section>
            </aside>
        </div>
    </div>

    @include('filament.shared.image-viewer-modal')
</x-filament-panels::page>
