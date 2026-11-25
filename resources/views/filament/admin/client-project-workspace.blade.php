@php
    use App\Models\ClientProjectAddendum;
    use App\Support\Money;

    $d = $this->viewData();
    $record = $d['record'];
    $status = $record->status;
    $tabs = [
        'overview' => ['label' => __('client.tab_overview_estimation'), 'icon' => 'heroicon-o-document-text'],
        'progress' => ['label' => __('client.tab_progress_checklist'), 'icon' => 'heroicon-o-clipboard-document-check'],
        'discussion' => ['label' => __('client.tab_discussion_revisions'), 'icon' => 'heroicon-o-chat-bubble-left-right'],
    ];
    if ($d['canSeePaymentsTab']) {
        $tabs['payments'] = ['label' => __('client.tab_payments_terms'), 'icon' => 'heroicon-o-banknotes'];
    }
    $tabs['team'] = ['label' => __('client.tab_team_buyer_access'), 'icon' => 'heroicon-o-users'];
    $tabs['reviews'] = ['label' => __('client.tab_reviews'), 'icon' => 'heroicon-o-star'];
@endphp

<x-filament-panels::page>
    <div class="gv-stack">
        {{-- Status bar & Active Collaborator indicator --}}
        <section class="gv-card">
            <div class="gv-card-body gv-workspace-meta-bar">
                <div class="gv-workspace-meta-badges">
                    <x-ui.badge
                        :label="$status?->label ?? '—'"
                        :tone="$status?->color ?? 'gray'"
                        icon="heroicon-o-flag"
                    />
                    <x-ui.badge
                        :label="$record->code"
                        tone="gray"
                        icon="heroicon-o-hashtag"
                    />
                    @if ($record->trashed())
                        <x-ui.badge :label="__('admin.trash')" tone="danger" icon="heroicon-o-trash" />
                    @endif
                    @if ($d['isActiveCollaborator'])
                        <x-ui.badge
                            :label="__('client.active_collaborator_badge')"
                            tone="info"
                            icon="heroicon-o-user-group"
                        />
                    @endif
                </div>
                <div class="gv-workspace-meta-stats">
                    @if ($d['canViewFinancials'])
                        <span>
                            <small>{{ __('client.active_total_amount') }}</small>
                            <strong>{{ Money::format((int) $record->active_total_amount, $record->currency) }}</strong>
                        </span>
                    @endif
                    <span>
                        <small>{{ __('client.estimated_end_date') }}</small>
                        <strong>{{ $record->estimated_end_date?->translatedFormat($d['dateFormat']) ?? '—' }}</strong>
                    </span>
                    <span>
                        <small>{{ __('client.revision_quota') }}</small>
                        <strong>
                            {{ $record->revision_count }}
                            @if ($record->revision_limit !== null)
                                / {{ $record->revision_limit }}
                            @endif
                        </strong>
                    </span>
                </div>
            </div>
        </section>

        @if ($d['isActiveCollaborator'])
            <div class="gv-notice gv-notice-info" role="status">
                <x-filament::icon icon="heroicon-o-user-group" class="gv-notice-icon" />
                <div>
                    <strong>{{ __('client.active_collaborator_title') }}</strong>
                    <p>{{ __('client.active_collaborator_desc') }}</p>
                </div>
            </div>
        @endif

        @if (filled($record->status_reason) && in_array($status?->code, ['on_hold', 'cancelled'], true))
            <div class="gv-notice {{ $status?->code === 'cancelled' ? 'gv-notice-danger' : 'gv-notice-warning' }}" role="status">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="gv-notice-icon" />
                <div>
                    <strong>{{ __('client.status_reason') }} ({{ $status?->label }})</strong>
                    <p>{{ $record->status_reason }}</p>
                </div>
            </div>
        @endif

        @if (filled($record->estimation_adjustment_note) && $record->estimation_approved_at === null)
            <div class="gv-notice gv-notice-warning" role="status">
                <x-filament::icon icon="heroicon-o-chat-bubble-bottom-center-text" class="gv-notice-icon" />
                <div>
                    <strong>{{ __('client.buyer_adjustment_requested_title') }}</strong>
                    <p>{{ $record->estimation_adjustment_note }}</p>
                </div>
            </div>
        @endif

        {{-- 6-Tab Workspace Navigation --}}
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
                <section class="gv-card">
                    <header class="gv-card-header">
                        <x-filament::icon icon="heroicon-o-briefcase" class="gv-card-icon" />
                        <div>
                            <h2>{{ __('client.project_overview_heading') }}</h2>
                            <p>{{ $status?->description_text ?? __('client.project_overview_desc') }}</p>
                        </div>
                        @if ($record->estimation_approved_at)
                            <x-ui.badge
                                :label="__('client.estimation_approved_badge')"
                                tone="success"
                                icon="heroicon-o-check-circle"
                            />
                        @elseif ($status?->code === 'estimation')
                            <x-ui.badge
                                :label="__('client.estimation_awaiting_buyer_badge')"
                                tone="warning"
                                icon="heroicon-o-clock"
                            />
                        @endif
                    </header>
                    <div class="gv-card-body gv-stack">
                        <dl class="gv-facts">
                            <div>
                                <dt>{{ __('admin.models.BuyerProfile') }}</dt>
                                <dd>{{ $record->buyerProfile?->display_name ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('admin.email_address') }}</dt>
                                <dd>{{ $record->buyerProfile?->user?->email ?? '—' }}</dd>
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
                                <dt>{{ __('client.estimation_sent_at') }}</dt>
                                <dd>{{ $record->estimation_sent_at?->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) ?? '—' }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('client.estimation_approved_at') }}</dt>
                                <dd>
                                    @if ($record->estimation_approved_at)
                                        {{ $record->estimation_approved_at->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}
                                        @if ($record->estimationApprover)
                                            · {{ $record->estimationApprover->name }}
                                        @endif
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>
                        </dl>

                        @if (filled($record->summary))
                            <div class="gv-workspace-subsection">
                                <h3>{{ __('client.project_summary') }}</h3>
                                <p class="gv-prose-plain">{{ $record->summary }}</p>
                            </div>
                        @endif

                        @if ($d['scopeHtml'])
                            <div class="gv-workspace-subsection">
                                <h3>{{ __('client.scope_markdown') }}</h3>
                                <div class="gv-markdown-prose">{!! $d['scopeHtml'] !!}</div>
                            </div>
                        @endif
                    </div>
                </section>

                {{-- Financial / RAB & Addendum Section (STRICTLY gated by viewFinancials) --}}
                @if ($d['canViewFinancials'])
                    <section class="gv-card">
                        <header class="gv-card-header">
                            <x-filament::icon icon="heroicon-o-calculator" class="gv-card-icon" />
                            <div>
                                <h2>{{ __('client.estimation_rab_heading') }}</h2>
                                <p>{{ __('client.estimation_rab_desc') }}</p>
                            </div>
                            <x-ui.badge :label="$record->currency" tone="primary" />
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
                                                <td colspan="4" class="gv-empty">{{ __('client.estimation_manual_no_items') }}</td>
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
                                                <tr>
                                                    <td colspan="3" class="gv-num">{{ __('client.tax_label', ['percent' => rtrim(rtrim(number_format((float) $record->tax_percent, 2, '.', ''), '0'), '.')]) }}</td>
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
                        </div>
                    </section>

                    {{-- Addendums Card --}}
                    <section class="gv-card">
                        <header class="gv-card-header">
                            <x-filament::icon icon="heroicon-o-document-plus" class="gv-card-icon" />
                            <div>
                                <h2>{{ __('client.addendums_heading') }}</h2>
                                <p>{{ __('client.addendums_desc') }}</p>
                            </div>
                            @if ($d['canManageFinancials'])
                                <x-filament::button
                                    wire:click="mountAction('proposeAddendum')"
                                    size="sm"
                                    color="primary"
                                    icon="heroicon-o-plus"
                                >
                                    {{ __('client.propose_addendum') }}
                                </x-filament::button>
                            @endif
                        </header>
                        <div class="gv-card-body gv-flush">
                            <div class="gv-table-scroll">
                                <table class="gv-mini-table">
                                    <thead>
                                        <tr>
                                            <th>{{ __('client.addendum_title') }}</th>
                                            <th class="gv-num">{{ __('client.amount_delta') }}</th>
                                            <th class="gv-num">{{ __('client.days_delta') }}</th>
                                            <th>{{ __('admin.status') }}</th>
                                            <th>{{ __('client.decision_info') }}</th>
                                            @if ($d['canManageFinancials'])
                                                <th class="gv-num">{{ __('client.actions') }}</th>
                                            @endif
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($d['addendums'] as $addendum)
                                            @php
                                                $addTone = match ($addendum->status) {
                                                    ClientProjectAddendum::STATUS_APPROVED => 'success',
                                                    ClientProjectAddendum::STATUS_REJECTED => 'danger',
                                                    default => 'warning',
                                                };
                                            @endphp
                                            <tr>
                                                <td>
                                                    <strong>{{ $addendum->title }}</strong>
                                                    <small>{{ $addendum->description }}</small>
                                                </td>
                                                <td class="gv-num">{{ Money::format((int) $addendum->amount_delta, $record->currency, signed: true) }}</td>
                                                <td class="gv-num">
                                                    @if ($addendum->days_delta !== 0)
                                                        {{ $addendum->days_delta > 0 ? '+' : '' }}{{ $addendum->days_delta }} {{ __('client.days_unit') }}
                                                    @else
                                                        —
                                                    @endif
                                                </td>
                                                <td>
                                                    <x-ui.badge
                                                        :label="__('client.addendum_status.'.$addendum->status)"
                                                        :tone="$addTone"
                                                        :icon="$addendum->isApproved() ? 'heroicon-o-lock-closed' : null"
                                                    />
                                                </td>
                                                <td>
                                                    @if ($addendum->decided_at)
                                                        {{ $addendum->decider?->name ?? '—' }}
                                                        <small>{{ $addendum->decided_at->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}</small>
                                                        @if (filled($addendum->decision_note))
                                                            <small>“{{ $addendum->decision_note }}”</small>
                                                        @endif
                                                    @else
                                                        <span class="gv-page-note">{{ __('client.awaiting_buyer_decision') }}</span>
                                                    @endif
                                                </td>
                                                @if ($d['canManageFinancials'])
                                                    <td class="gv-num">
                                                        @if ($addendum->isProposed())
                                                            <div class="gv-inline-actions">
                                                                <x-filament::button
                                                                    wire:click="mountAction('editAddendum', { addendum: '{{ $addendum->id }}' })"
                                                                    size="xs"
                                                                    color="gray"
                                                                    outlined
                                                                    icon="heroicon-o-pencil-square"
                                                                >
                                                                    {{ __('admin.edit') }}
                                                                </x-filament::button>
                                                                <x-filament::button
                                                                    wire:click="mountAction('deleteAddendum', { addendum: '{{ $addendum->id }}' })"
                                                                    size="xs"
                                                                    color="danger"
                                                                    outlined
                                                                    icon="heroicon-o-trash"
                                                                >
                                                                    {{ __('admin.delete') }}
                                                                </x-filament::button>
                                                            </div>
                                                        @elseif ($addendum->isApproved())
                                                            <span class="gv-page-note">{{ __('client.locked_label') }}</span>
                                                        @else
                                                            —
                                                        @endif
                                                    </td>
                                                @endif
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="{{ $d['canManageFinancials'] ? 6 : 5 }}" class="gv-empty">{{ __('client.no_addendums_yet') }}</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                @endif

                {{-- Internal Team Notes (clearly marked internal) --}}
                <section class="gv-card gv-internal-card">
                    <header class="gv-card-header">
                        <x-filament::icon icon="heroicon-o-lock-closed" class="gv-card-icon" />
                        <div>
                            <h2>{{ __('client.internal_notes_section') }}</h2>
                            <p>{{ __('client.internal_notes_help') }}</p>
                        </div>
                        <x-ui.badge :label="__('client.internal_only_badge')" tone="warning" icon="heroicon-o-lock-closed" />
                    </header>
                    <div class="gv-card-body">
                        @if (filled($record->internal_notes))
                            <p class="gv-prose-plain">{{ $record->internal_notes }}</p>
                        @else
                            <p class="gv-page-note">{{ __('client.no_internal_notes') }}</p>
                        @endif
                    </div>
                </section>
            </div>
        @endif

        {{-- TAB 2: Tahapan & Check Progres (Placeholder Fase 4) --}}
        @if ($activeTab === 'progress')
            <section class="gv-card">
                <header class="gv-card-header">
                    <x-filament::icon icon="heroicon-o-clipboard-document-check" class="gv-card-icon" />
                    <div>
                        <h2>{{ __('client.tab_progress_checklist') }}</h2>
                        <p>{{ __('client.placeholder_phase4_progress_desc') }}</p>
                    </div>
                    <x-ui.badge :label="__('client.coming_in_phase', ['phase' => 4])" tone="gray" />
                </header>
                <div class="gv-card-body">
                    <div class="gv-empty">
                        <p>{{ __('client.placeholder_phase4_progress_body') }}</p>
                    </div>
                </div>
            </section>
        @endif

        {{-- TAB 3: Diskusi & Revisi (Placeholder Fase 4) --}}
        @if ($activeTab === 'discussion')
            <section class="gv-card">
                <header class="gv-card-header">
                    <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="gv-card-icon" />
                    <div>
                        <h2>{{ __('client.tab_discussion_revisions') }}</h2>
                        <p>{{ __('client.placeholder_phase4_discussion_desc') }}</p>
                    </div>
                    <x-ui.badge :label="__('client.coming_in_phase', ['phase' => 4])" tone="gray" />
                </header>
                <div class="gv-card-body">
                    <div class="gv-empty">
                        <p>{{ __('client.placeholder_phase4_discussion_body') }}</p>
                    </div>
                </div>
            </section>
        @endif

        {{-- TAB 4: Pembayaran & Termin (Hidden from Developer, Placeholder Fase 5) --}}
        @if ($activeTab === 'payments' && $d['canSeePaymentsTab'])
            <section class="gv-card">
                <header class="gv-card-header">
                    <x-filament::icon icon="heroicon-o-banknotes" class="gv-card-icon" />
                    <div>
                        <h2>{{ __('client.tab_payments_terms') }}</h2>
                        <p>{{ __('client.placeholder_phase5_payments_desc') }}</p>
                    </div>
                    <x-ui.badge :label="__('client.coming_in_phase', ['phase' => 5])" tone="gray" />
                </header>
                <div class="gv-card-body">
                    <div class="gv-empty">
                        <p>{{ __('client.placeholder_phase5_payments_body') }}</p>
                    </div>
                </div>
            </section>
        @endif

        {{-- TAB 5: Tim PIC & Akses Buyer --}}
        @if ($activeTab === 'team')
            <div class="gv-stack">
                <section class="gv-card">
                    <header class="gv-card-header">
                        <x-filament::icon icon="heroicon-o-users" class="gv-card-icon" />
                        <div>
                            <h2>{{ __('client.project_team_section') }}</h2>
                            <p>{{ __('client.project_team_section_desc') }}</p>
                        </div>
                        @if ($d['canAssignTeam'])
                            <x-filament::button
                                wire:click="mountAction('manageTeam')"
                                size="sm"
                                color="primary"
                                icon="heroicon-o-users"
                            >
                                {{ __('client.manage_team') }}
                            </x-filament::button>
                        @endif
                    </header>
                    <div class="gv-card-body gv-flush">
                        <div class="gv-table-scroll">
                            <table class="gv-mini-table">
                                <thead>
                                    <tr>
                                        <th>{{ __('client.team_member') }}</th>
                                        <th>{{ __('admin.email_address') }}</th>
                                        <th>{{ __('client.project_role_label') }}</th>
                                        <th>{{ __('client.lead_pic') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($d['assignees'] as $member)
                                        <tr>
                                            <td><strong>{{ $member->name }}</strong></td>
                                            <td>{{ $member->email }}</td>
                                            <td>{{ filled($member->pivot?->project_role_label) ? $member->pivot->project_role_label : '—' }}</td>
                                            <td>
                                                @if ($member->pivot?->is_primary)
                                                    <x-ui.badge :label="__('client.lead_pic')" tone="primary" icon="heroicon-o-star" />
                                                @else
                                                    <span class="gv-page-note">—</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="4" class="gv-empty">{{ __('client.no_assignees_yet') }}</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <section class="gv-card">
                    <header class="gv-card-header">
                        <x-filament::icon icon="heroicon-o-key" class="gv-card-icon" />
                        <div>
                            <h2>{{ __('client.buyer_access_heading') }}</h2>
                            <p>{{ __('client.buyer_access_desc') }}</p>
                        </div>
                        @if ($d['canInviteBuyer'])
                            <x-filament::button
                                wire:click="mountAction('inviteProjectBuyer')"
                                size="sm"
                                color="gray"
                                outlined
                                icon="heroicon-o-paper-airplane"
                            >
                                {{ __('client.invite_buyer_to_project') }}
                            </x-filament::button>
                        @endif
                    </header>
                    <div class="gv-card-body gv-flush">
                        <div class="gv-table-scroll">
                            <table class="gv-mini-table">
                                <thead>
                                    <tr>
                                        <th>{{ __('client.buyer_name') }}</th>
                                        <th>{{ __('admin.email_address') }}</th>
                                        <th>{{ __('admin.status') }}</th>
                                        <th>{{ __('client.invited_by') }}</th>
                                        <th>{{ __('client.accepted_at') }}</th>
                                        @if ($d['canManageBuyers'])
                                            <th class="gv-num">{{ __('client.actions') }}</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($d['buyerAccesses'] as $access)
                                        <tr>
                                            <td>
                                                <strong>{{ $access->user?->name ?? '—' }}</strong>
                                                @if ($access->is_primary_buyer)
                                                    <x-ui.badge :label="__('client.primary_buyer_badge')" tone="info" />
                                                @endif
                                            </td>
                                            <td>{{ $access->user?->email ?? '—' }}</td>
                                            <td>
                                                @if ($access->isActiveAccess())
                                                    <x-ui.badge :label="__('client.access_active')" tone="success" />
                                                @elseif ($access->revoked_at !== null)
                                                    <x-ui.badge :label="__('client.access_revoked')" tone="danger" />
                                                @else
                                                    <x-ui.badge :label="__('client.access_pending')" tone="warning" />
                                                @endif
                                            </td>
                                            <td>{{ $access->inviter?->name ?? '—' }}</td>
                                            <td>{{ $access->accepted_at?->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) ?? '—' }}</td>
                                            @if ($d['canManageBuyers'])
                                                <td class="gv-num">
                                                    @if ($access->isActiveAccess())
                                                        <x-filament::button
                                                            wire:click="mountAction('revokeBuyerAccess', { access: '{{ $access->id }}' })"
                                                            size="xs"
                                                            color="danger"
                                                            outlined
                                                            icon="heroicon-o-no-symbol"
                                                        >
                                                            {{ __('client.revoke_buyer_access') }}
                                                        </x-filament::button>
                                                    @else
                                                        —
                                                    @endif
                                                </td>
                                            @endif
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="{{ $d['canManageBuyers'] ? 6 : 5 }}" class="gv-empty">{{ __('client.no_buyer_access_yet') }}</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                @if ($d['invitations']->isNotEmpty())
                    <section class="gv-card">
                        <header class="gv-card-header">
                            <x-filament::icon icon="heroicon-o-envelope-open" class="gv-card-icon" />
                            <div>
                                <h2>{{ __('client.project_invitations_heading') }}</h2>
                                <p>{{ __('client.project_invitations_desc') }}</p>
                            </div>
                        </header>
                        <div class="gv-card-body gv-flush">
                            <div class="gv-table-scroll">
                                <table class="gv-mini-table">
                                    <thead>
                                        <tr>
                                            <th>{{ __('admin.email_address') }}</th>
                                            <th>{{ __('client.buyer_name') }}</th>
                                            <th>{{ __('client.invitation_status') }}</th>
                                            <th>{{ __('client.email_delivery_status') }}</th>
                                            <th>{{ __('client.expires_at') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($d['invitations'] as $inv)
                                            @php
                                                $eff = $inv->effectiveStatusCode();
                                                $invTone = match ($eff) {
                                                    'accepted' => 'success',
                                                    'revoked' => 'danger',
                                                    'expired' => 'gray',
                                                    default => 'warning',
                                                };
                                            @endphp
                                            <tr>
                                                <td>{{ $inv->email }}</td>
                                                <td>{{ $inv->buyer_name }}</td>
                                                <td><x-ui.badge :label="$eff === 'expired' ? __('client.status_expired') : ($inv->status?->label ?? '—')" :tone="$invTone" /></td>
                                                <td><x-ui.badge :label="__('client.delivery.'.($inv->delivery_status ?: 'pending'))" tone="gray" /></td>
                                                <td>{{ $inv->expires_at?->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) ?? '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </section>
                @endif
            </div>
        @endif

        {{-- TAB 6: Review & Penilaian (Placeholder Fase 6) --}}
        @if ($activeTab === 'reviews')
            <section class="gv-card">
                <header class="gv-card-header">
                    <x-filament::icon icon="heroicon-o-star" class="gv-card-icon" />
                    <div>
                        <h2>{{ __('client.tab_reviews') }}</h2>
                        <p>{{ __('client.placeholder_phase6_reviews_desc') }}</p>
                    </div>
                    <x-ui.badge :label="__('client.coming_in_phase', ['phase' => 6])" tone="gray" />
                </header>
                <div class="gv-card-body">
                    <div class="gv-empty">
                        <p>{{ __('client.placeholder_phase6_reviews_body') }}</p>
                    </div>
                </div>
            </section>
        @endif
    </div>
</x-filament-panels::page>
