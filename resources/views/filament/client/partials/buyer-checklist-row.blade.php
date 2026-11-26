@php
    use App\Models\ClientChecklistItem;

    $checkStatus = $item->buyer_check_status;
    $checkTone = match ($checkStatus) {
        ClientChecklistItem::BUYER_CHECK_VERIFIED => 'success',
        ClientChecklistItem::BUYER_CHECK_NEEDS_REVISION => 'danger',
        default => $item->is_completed ? 'warning' : 'gray',
    };
    $checkLabel = match ($checkStatus) {
        ClientChecklistItem::BUYER_CHECK_VERIFIED => __('client.buyer_check_verified'),
        ClientChecklistItem::BUYER_CHECK_NEEDS_REVISION => __('client.buyer_check_needs_revision'),
        default => $item->is_completed ? __('client.buyer_check_ready_for_you') : __('client.checklist_in_progress'),
    };
@endphp

<li class="gv-checklist-row {{ $item->is_completed ? 'gv-is-done' : '' }}">
    <div class="gv-checklist-main">
        <span
            class="gv-check-indicator {{ $item->is_completed ? 'gv-checked' : '' }}"
            aria-hidden="true"
        >
            @if ($item->is_completed)
                <x-filament::icon icon="heroicon-o-check" class="gv-check-toggle-icon" />
            @endif
        </span>
        <div class="gv-checklist-copy">
            <div class="gv-checklist-title-line">
                <strong>{{ $item->title }}</strong>
                <x-ui.badge :label="$checkLabel" :tone="$checkTone" />
            </div>
            @if (filled($item->description))
                <p class="gv-checklist-desc">{{ $item->description }}</p>
            @endif
            @if ($item->buyer_checked_at)
                <div class="gv-checklist-meta">
                    <span>{{ __('client.buyer_checked_meta', [
                        'name' => $item->buyerChecker?->name ?? __('client.role_badge_buyer'),
                        'time' => $item->buyer_checked_at->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']),
                    ]) }}</span>
                </div>
            @endif
            @if (filled($item->buyer_check_note))
                <p class="gv-buyer-note-quote {{ $checkStatus === ClientChecklistItem::BUYER_CHECK_NEEDS_REVISION ? 'gv-quote-danger' : '' }}">
                    “{{ $item->buyer_check_note }}”
                </p>
            @endif
        </div>
    </div>

    @if ($item->is_completed && $checkStatus !== ClientChecklistItem::BUYER_CHECK_VERIFIED)
        <div class="gv-inline-actions">
            <x-filament::button
                wire:click="verifyChecklistItem('{{ $item->id }}')"
                size="xs"
                color="success"
                icon="heroicon-o-check-circle"
            >
                {{ __('client.mark_item_verified_btn') }}
            </x-filament::button>
            <x-filament::button
                wire:click="mountAction('requestChecklistRevision', { item: '{{ $item->id }}' })"
                size="xs"
                color="danger"
                outlined
                icon="heroicon-o-arrow-path"
            >
                {{ __('client.request_item_revision_btn') }}
            </x-filament::button>
        </div>
    @endif
</li>
