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
        default => $item->is_completed ? __('client.buyer_check_awaiting') : __('client.checklist_in_progress'),
    };
@endphp

<li class="gv-checklist-row {{ $item->is_completed ? 'gv-is-done' : '' }}">
    <div class="gv-checklist-main">
        <button
            type="button"
            wire:click="toggleChecklistItem('{{ $item->id }}')"
            @disabled(! $d['canUpdateProgress'])
            class="gv-check-toggle {{ $item->is_completed ? 'gv-checked' : '' }}"
            aria-pressed="{{ $item->is_completed ? 'true' : 'false' }}"
            aria-label="{{ $item->is_completed ? __('client.mark_checklist_incomplete') : __('client.mark_checklist_complete') }}: {{ $item->title }}"
        >
            @if ($item->is_completed)
                <x-filament::icon icon="heroicon-o-check" class="gv-check-toggle-icon" />
            @endif
        </button>

        <div class="gv-checklist-copy">
            <div class="gv-checklist-title-line">
                <strong class="{{ $item->is_completed ? 'gv-line-through' : '' }}">{{ $item->title }}</strong>
                <x-ui.badge :label="$checkLabel" :tone="$checkTone" />
            </div>
            @if (filled($item->description))
                <p class="gv-checklist-desc">{{ $item->description }}</p>
            @endif
            <div class="gv-checklist-meta">
                @if ($item->assignee)
                    <span>{{ __('client.assignee_label') }}: {{ $item->assignee->name }}</span>
                @endif
                @if ($item->is_completed && $item->completed_at)
                    <span>· {{ __('client.completed_by_meta', [
                        'name' => $item->completer?->name ?? __('admin.system'),
                        'time' => $item->completed_at->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']),
                    ]) }}</span>
                @endif
                @if ($item->buyer_checked_at && $item->buyerChecker)
                    <span>· {{ __('client.buyer_checked_meta', [
                        'name' => $item->buyerChecker->name,
                        'time' => $item->buyer_checked_at->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']),
                    ]) }}</span>
                @endif
            </div>
            @if (filled($item->buyer_check_note))
                <p class="gv-buyer-note-quote {{ $checkStatus === ClientChecklistItem::BUYER_CHECK_NEEDS_REVISION ? 'gv-quote-danger' : '' }}">
                    “{{ $item->buyer_check_note }}”
                </p>
            @endif
        </div>
    </div>

    @if ($d['canUpdateProgress'] || $d['canDeleteProgress'])
        <div class="gv-inline-actions">
            @if ($d['canUpdateProgress'])
                <x-filament::button
                    wire:click="mountAction('editChecklistItem', { item: '{{ $item->id }}' })"
                    size="xs"
                    color="gray"
                    outlined
                    icon="heroicon-o-pencil-square"
                >
                    {{ __('admin.edit') }}
                </x-filament::button>
            @endif
            @if ($d['canDeleteProgress'])
                <x-filament::button
                    wire:click="mountAction('deleteChecklistItem', { item: '{{ $item->id }}' })"
                    size="xs"
                    color="danger"
                    outlined
                    icon="heroicon-o-trash"
                >
                    {{ __('admin.delete') }}
                </x-filament::button>
            @endif
        </div>
    @endif
</li>
