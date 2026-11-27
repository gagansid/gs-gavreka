@php
    use App\Models\ClientProjectEstimationNote;
    use App\Support\Money;

    $notes = $d['estimationNotes'] ?? collect();
    $roleBadges = $d['authorRoleBadges'] ?? [];
    $record = $d['record'];
    $legacyNote = $notes->isEmpty() && filled($record->estimation_adjustment_note) && $record->estimation_approved_at === null
        ? $record->estimation_adjustment_note
        : null;
    $canReply = (bool) ($canReply ?? false);
@endphp

@if ($notes->isNotEmpty() || $legacyNote !== null)
    <div class="gv-est-history">
        <div class="gv-est-history-head">
            <div class="gv-est-history-title">
                <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="gv-est-history-icon" />
                <div>
                    <h3>{{ __('client.estimation_history_heading') }}</h3>
                    <p>{{ __('client.estimation_history_desc') }}</p>
                </div>
            </div>
            @if ($canReply)
                <x-filament::button
                    wire:click="mountAction('replyEstimationAdjustment')"
                    size="xs"
                    color="primary"
                    icon="heroicon-o-paper-airplane"
                >
                    {{ __('client.reply_estimation_adjustment_btn') }}
                </x-filament::button>
            @endif
        </div>

        <ol class="gv-est-history-list">
            @foreach ($notes as $note)
                @php
                    $isBuyerReq = $note->kind === ClientProjectEstimationNote::KIND_BUYER_REQUEST;
                    $authorBadge = $roleBadges[$note->author_id] ?? [
                        'label' => $isBuyerReq ? __('client.role_badge_buyer') : __('client.role_badge_admin_gavreka'),
                        'tone' => $isBuyerReq ? 'info' : 'warning',
                    ];
                @endphp
                <li class="gv-est-history-item {{ $isBuyerReq ? 'gv-est-history-buyer' : 'gv-est-history-admin' }}">
                    <div class="gv-est-history-meta">
                        <div class="gv-est-history-author">
                            <strong>{{ $note->author?->name ?? __('admin.system') }}</strong>
                            <x-ui.badge :label="$authorBadge['label']" :tone="$authorBadge['tone']" />
                            <x-ui.badge
                                :label="$isBuyerReq ? __('client.estimation_note_kind_buyer_request') : __('client.estimation_note_kind_admin_reply')"
                                :tone="$isBuyerReq ? 'warning' : 'primary'"
                            />
                        </div>
                        <div class="gv-est-history-right">
                            <span class="gv-est-history-amount" title="{{ __('client.active_total_amount') }}">
                                {{ Money::format((int) $note->amount_snapshot, $note->currency) }}
                            </span>
                            <time>{{ $note->created_at?->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}</time>
                        </div>
                    </div>
                    <p class="gv-est-history-body">{{ $note->body }}</p>
                </li>
            @endforeach

            @if ($legacyNote !== null)
                <li class="gv-est-history-item gv-est-history-buyer">
                    <div class="gv-est-history-meta">
                        <div class="gv-est-history-author">
                            <strong>{{ __('client.role_badge_buyer') }}</strong>
                            <x-ui.badge :label="__('client.estimation_note_kind_buyer_request')" tone="warning" />
                        </div>
                    </div>
                    <p class="gv-est-history-body">{{ $legacyNote }}</p>
                </li>
            @endif
        </ol>
    </div>
@endif
