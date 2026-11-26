@php
    use App\Models\ClientChecklistItem;
    use App\Services\ContentRenderer;

    $summary = $d['progressSummary'];
    $milestones = $d['milestones'];
    $unassignedItems = $d['unassignedChecklistItems'];
    $updates = $d['progressUpdates'];
    $roleBadges = $d['authorRoleBadges'];
@endphp

<div class="gv-stack">
    {{-- K10 Real-time Progress Overview Card --}}
    <section class="gv-card">
        <header class="gv-card-header">
            <x-filament::icon icon="heroicon-o-chart-bar" class="gv-card-icon" />
            <div>
                <h2>{{ __('client.progress_overview_heading') }}</h2>
                <p>
                    {{ __('client.progress_summary_line', [
                        'percent' => $summary['percent'],
                        'completed' => $summary['completed_items'],
                        'total' => $summary['total_items'],
                        'verified' => $summary['buyer_verified_items'],
                    ]) }}
                </p>
            </div>
            <div class="gv-inline-actions">
                @if ($summary['mode'] === 'weighted')
                    <x-ui.badge :label="__('client.progress_weighted_badge')" tone="info" icon="heroicon-o-scale" />
                @endif
                @if ($summary['needs_revision_items'] > 0)
                    <x-ui.badge
                        :label="__('client.progress_needs_revision_count', ['count' => $summary['needs_revision_items']])"
                        tone="danger"
                        icon="heroicon-o-exclamation-circle"
                    />
                @endif
                @if ($d['canCreateProgress'])
                    <x-filament::button
                        wire:click="mountAction('createMilestone')"
                        size="sm"
                        color="gray"
                        outlined
                        icon="heroicon-o-flag"
                    >
                        {{ __('client.add_milestone') }}
                    </x-filament::button>
                    <x-filament::button
                        wire:click="mountAction('createProgressUpdate')"
                        size="sm"
                        color="primary"
                        icon="heroicon-o-plus"
                    >
                        {{ __('client.post_progress_update') }}
                    </x-filament::button>
                @endif
            </div>
        </header>
        <div class="gv-card-body gv-stack">
            <div class="gv-progress-meter-wrap">
                <div class="gv-progress-meter-head">
                    <strong class="gv-progress-percent">{{ $summary['percent'] }}%</strong>
                    <span class="gv-page-note">
                        {{ __('client.progress_counts_detail', [
                            'completed' => $summary['completed_items'],
                            'total' => $summary['total_items'],
                            'verified' => $summary['buyer_verified_items'],
                        ]) }}
                    </span>
                </div>
                <div
                    class="gv-progress-track"
                    role="progressbar"
                    aria-valuenow="{{ $summary['percent'] }}"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-label="{{ __('client.progress_overview_heading') }}"
                >
                    <div class="gv-progress-fill" style="width: {{ $summary['percent'] }}%;"></div>
                </div>
            </div>

            @if ($d['canCreateProgress'])
                <form wire:submit="addQuickChecklistItem" class="gv-quick-check-form" novalidate>
                    <div class="gv-quick-check-inputs">
                        <input
                            type="text"
                            wire:model="quickChecklistTitle"
                            class="gv-native-input"
                            placeholder="{{ __('client.quick_checklist_placeholder') }}"
                            maxlength="255"
                        />
                        @if ($milestones->isNotEmpty())
                            <select wire:model="quickChecklistMilestoneId" class="gv-native-select" aria-label="{{ __('client.milestone') }}">
                                <option value="">{{ __('client.checklist_no_milestone') }}</option>
                                @foreach ($milestones as $milestone)
                                    <option value="{{ $milestone->id }}">{{ $milestone->title }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                    <x-filament::button type="submit" size="sm" color="primary" icon="heroicon-o-plus">
                        {{ __('client.quick_add_checklist_btn') }}
                    </x-filament::button>
                </form>
                @error('quickChecklistTitle')
                    <p class="gv-field-error">{{ $message }}</p>
                @enderror
            @endif
        </div>
    </section>

    {{-- Milestones & Checklist Items --}}
    <section class="gv-card">
        <header class="gv-card-header">
            <x-filament::icon icon="heroicon-o-clipboard-document-check" class="gv-card-icon" />
            <div>
                <h2>{{ __('client.milestones_and_checklist_heading') }}</h2>
                <p>{{ __('client.milestones_and_checklist_desc') }}</p>
            </div>
            @if ($d['canCreateProgress'])
                <x-filament::button
                    wire:click="mountAction('createChecklistItem')"
                    size="sm"
                    color="gray"
                    outlined
                    icon="heroicon-o-plus"
                >
                    {{ __('client.add_checklist_item') }}
                </x-filament::button>
            @endif
        </header>
        <div class="gv-card-body gv-stack">
            @if ($milestones->isEmpty() && $unassignedItems->isEmpty())
                <div class="gv-empty">
                    <p>{{ __('client.no_milestones_or_checklists_yet') }}</p>
                </div>
            @else
                @foreach ($milestones as $milestone)
                    @php
                        $mSummary = collect($summary['milestones'])->firstWhere('id', $milestone->id);
                        $mPercent = $mSummary['percent'] ?? 0;
                        $mDone = $mSummary['completed_items'] ?? 0;
                        $mTotal = $mSummary['total_items'] ?? 0;
                    @endphp
                    <article class="gv-milestone-card">
                        <header class="gv-milestone-head">
                            <div class="gv-milestone-title-group">
                                <div class="gv-milestone-badges">
                                    <h3>{{ $milestone->title }}</h3>
                                    <x-ui.badge
                                        :label="$milestone->status?->label ?? '—'"
                                        :tone="$milestone->status?->color ?? 'gray'"
                                    />
                                    @if ($milestone->weight_percent !== null)
                                        <x-ui.badge
                                            :label="__('client.weight_badge', ['weight' => $milestone->weight_percent])"
                                            tone="info"
                                        />
                                    @endif
                                </div>
                                @if (filled($milestone->description))
                                    <p class="gv-milestone-desc">{{ $milestone->description }}</p>
                                @endif
                                <div class="gv-milestone-meta">
                                    <span>{{ $mPercent }}% ({{ $mDone }}/{{ $mTotal }})</span>
                                    @if ($milestone->assignee)
                                        <span>· {{ __('client.assignee_label') }}: <strong>{{ $milestone->assignee->name }}</strong></span>
                                    @endif
                                    @if ($milestone->due_date)
                                        <span>· {{ __('client.due_date') }}: <strong>{{ $milestone->due_date->translatedFormat($d['dateFormat']) }}</strong></span>
                                    @endif
                                </div>
                            </div>
                            <div class="gv-inline-actions">
                                @if ($d['canCreateProgress'])
                                    <x-filament::button
                                        wire:click="mountAction('createChecklistItem', { milestone: '{{ $milestone->id }}' })"
                                        size="xs"
                                        color="gray"
                                        outlined
                                        icon="heroicon-o-plus"
                                    >
                                        {{ __('client.add_item_short') }}
                                    </x-filament::button>
                                @endif
                                @if ($d['canUpdateProgress'])
                                    <x-filament::button
                                        wire:click="mountAction('editMilestone', { milestone: '{{ $milestone->id }}' })"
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
                                        wire:click="mountAction('deleteMilestone', { milestone: '{{ $milestone->id }}' })"
                                        size="xs"
                                        color="danger"
                                        outlined
                                        icon="heroicon-o-trash"
                                    >
                                        {{ __('admin.delete') }}
                                    </x-filament::button>
                                @endif
                            </div>
                        </header>

                        @if ($milestone->checklistItems->isNotEmpty())
                            <ul class="gv-checklist-list">
                                @foreach ($milestone->checklistItems as $item)
                                    @include('filament.admin.partials.checklist-item-row', ['item' => $item, 'd' => $d])
                                @endforeach
                            </ul>
                        @else
                            <p class="gv-page-note gv-milestone-empty">{{ __('client.milestone_no_checklist_items') }}</p>
                        @endif
                    </article>
                @endforeach

                @if ($unassignedItems->isNotEmpty())
                    <article class="gv-milestone-card">
                        <header class="gv-milestone-head">
                            <div class="gv-milestone-title-group">
                                <h3>{{ __('client.general_checklist_heading') }}</h3>
                                <p class="gv-milestone-desc">{{ __('client.general_checklist_desc') }}</p>
                            </div>
                        </header>
                        <ul class="gv-checklist-list">
                            @foreach ($unassignedItems as $item)
                                @include('filament.admin.partials.checklist-item-row', ['item' => $item, 'd' => $d])
                            @endforeach
                        </ul>
                    </article>
                @endif
            @endif
        </div>
    </section>

    {{-- Progress Updates Timeline --}}
    <section class="gv-card">
        <header class="gv-card-header">
            <x-filament::icon icon="heroicon-o-newspaper" class="gv-card-icon" />
            <div>
                <h2>{{ __('client.progress_timeline_heading') }}</h2>
                <p>{{ __('client.progress_timeline_desc') }}</p>
            </div>
            @if ($d['canCreateProgress'])
                <x-filament::button
                    wire:click="mountAction('createProgressUpdate')"
                    size="sm"
                    color="primary"
                    icon="heroicon-o-plus"
                >
                    {{ __('client.post_progress_update') }}
                </x-filament::button>
            @endif
        </header>
        <div class="gv-card-body gv-stack">
            @forelse ($updates as $update)
                @php
                    $badge = $roleBadges[$update->author_id] ?? ['label' => __('client.role_badge_admin_gavreka'), 'tone' => 'warning'];
                @endphp
                <article class="gv-update-card">
                    <header class="gv-update-head">
                        <div class="gv-update-meta-col">
                            <div class="gv-update-title-row">
                                <h3>{{ $update->title }}</h3>
                                @if ($update->requires_buyer_check)
                                    <x-ui.badge
                                        :label="__('client.requires_buyer_check_badge')"
                                        tone="warning"
                                        icon="heroicon-o-eye"
                                    />
                                @endif
                                @if ($update->milestone)
                                    <x-ui.badge :label="$update->milestone->title" tone="gray" icon="heroicon-o-flag" />
                                @endif
                            </div>
                            <div class="gv-update-byline">
                                <strong>{{ $update->author?->name ?? __('admin.system') }}</strong>
                                <x-ui.badge :label="$badge['label']" :tone="$badge['tone']" />
                                <time>{{ ($update->published_at ?? $update->created_at)?->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}</time>
                            </div>
                        </div>
                        <div class="gv-inline-actions">
                            @if ($d['canCommentProgress'])
                                <x-filament::button
                                    wire:click="mountAction('postProjectComment', { target_type: 'update', target_id: '{{ $update->id }}' })"
                                    size="xs"
                                    color="gray"
                                    outlined
                                    icon="heroicon-o-chat-bubble-left-right"
                                >
                                    {{ __('client.reply_comment') }} ({{ $update->buyer_comments_count ?? 0 }})
                                </x-filament::button>
                            @endif
                            @if ($d['canDeleteProgress'])
                                <x-filament::button
                                    wire:click="mountAction('deleteProgressUpdate', { update: '{{ $update->id }}' })"
                                    size="xs"
                                    color="danger"
                                    outlined
                                    icon="heroicon-o-trash"
                                >
                                    {{ __('admin.delete') }}
                                </x-filament::button>
                            @endif
                        </div>
                    </header>

                    <div class="gv-markdown-prose">
                        {!! ContentRenderer::render($update->body_markdown) !!}
                    </div>

                    @if (filled($update->preview_url))
                        <div class="gv-update-preview-link">
                            <x-filament::button
                                tag="a"
                                :href="$update->preview_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                size="xs"
                                color="info"
                                outlined
                                icon="heroicon-o-arrow-top-right-on-square"
                            >
                                {{ __('client.open_preview_url') }}
                            </x-filament::button>
                            <span class="gv-page-note">{{ $update->preview_url }}</span>
                        </div>
                    @endif

                    @if ($update->attachments->isNotEmpty())
                        <div class="gv-attachment-grid">
                            @foreach ($update->attachments as $att)
                                @include('filament.shared.attachment-chip', ['attachment' => $att, 'panel' => 'admin'])
                            @endforeach
                        </div>
                    @endif
                </article>
            @empty
                <div class="gv-empty">
                    <p>{{ __('client.no_progress_updates_yet') }}</p>
                </div>
            @endforelse
        </div>
    </section>
</div>
