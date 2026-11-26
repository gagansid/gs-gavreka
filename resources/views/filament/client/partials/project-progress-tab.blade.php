@php
    use App\Models\ClientChecklistItem;
    use App\Services\ContentRenderer;
    use App\Support\UploadLimits;
    use Illuminate\Support\Number;

    $record = $d['record'];
    $buyer = $d['buyer'];
    $summary = $d['progressSummary'];
    $milestones = $d['milestones'];
    $unassignedItems = $d['unassignedChecklistItems'];
    $updates = $d['progressUpdates'];
    $roleBadges = $d['authorRoleBadges'];
    $maxUploadLabel = Number::fileSize(UploadLimits::effectiveKb() * 1024);
@endphp

<div class="gv-stack">
    {{-- Transparent Automatic Progress Card (K10) --}}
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
            @if ($summary['mode'] === 'weighted')
                <x-ui.badge :label="__('client.progress_weighted_badge')" tone="info" icon="heroicon-o-scale" />
            @endif
        </header>
        <div class="gv-card-body">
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
        </div>
    </section>

    {{-- Milestones & Buyer Sign-off Checklist --}}
    <section class="gv-card">
        <header class="gv-card-header">
            <x-filament::icon icon="heroicon-o-clipboard-document-check" class="gv-card-icon" />
            <div>
                <h2>{{ __('client.buyer_milestones_heading') }}</h2>
                <p>{{ __('client.buyer_milestones_desc') }}</p>
            </div>
            @if ($summary['awaiting_buyer_check_items'] > 0)
                <x-ui.badge
                    :label="__('client.awaiting_your_verification_badge', ['count' => $summary['awaiting_buyer_check_items']])"
                    tone="warning"
                    icon="heroicon-o-bell-alert"
                />
            @endif
        </header>
        <div class="gv-card-body gv-stack">
            @if ($milestones->isEmpty() && $unassignedItems->isEmpty())
                <div class="gv-empty"><p>{{ __('client.buyer_placeholder_progress') }}</p></div>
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
                                        <x-ui.badge :label="__('client.weight_badge', ['weight' => $milestone->weight_percent])" tone="info" />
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
                        </header>

                        @if ($milestone->checklistItems->isNotEmpty())
                            <ul class="gv-checklist-list">
                                @foreach ($milestone->checklistItems as $item)
                                    @include('filament.client.partials.buyer-checklist-row', ['item' => $item, 'd' => $d])
                                @endforeach
                            </ul>
                        @endif
                    </article>
                @endforeach

                @if ($unassignedItems->isNotEmpty())
                    <article class="gv-milestone-card">
                        <header class="gv-milestone-head">
                            <div class="gv-milestone-title-group">
                                <h3>{{ __('client.general_checklist_heading') }}</h3>
                            </div>
                        </header>
                        <ul class="gv-checklist-list">
                            @foreach ($unassignedItems as $item)
                                @include('filament.client.partials.buyer-checklist-row', ['item' => $item, 'd' => $d])
                            @endforeach
                        </ul>
                    </article>
                @endif
            @endif
        </div>
    </section>

    {{-- Progress Updates Timeline + Inline Buyer Comment Forms --}}
    <section class="gv-card">
        <header class="gv-card-header">
            <x-filament::icon icon="heroicon-o-newspaper" class="gv-card-icon" />
            <div>
                <h2>{{ __('client.progress_timeline_heading') }}</h2>
                <p>{{ __('client.buyer_timeline_desc') }}</p>
            </div>
        </header>
        <div class="gv-card-body gv-stack">
            @forelse ($updates as $update)
                @php
                    $authorBadge = $roleBadges[$update->author_id] ?? ['label' => __('client.role_badge_admin_gavreka'), 'tone' => 'warning'];
                @endphp
                <article class="gv-update-card">
                    <header class="gv-update-head">
                        <div class="gv-update-meta-col">
                            <div class="gv-update-title-row">
                                <h3>{{ $update->title }}</h3>
                                @if ($update->requires_buyer_check)
                                    <x-ui.badge
                                        :label="__('client.requires_buyer_check_buyer_badge')"
                                        tone="warning"
                                        icon="heroicon-o-bell-alert"
                                    />
                                @endif
                                @if ($update->milestone)
                                    <x-ui.badge :label="$update->milestone->title" tone="gray" icon="heroicon-o-flag" />
                                @endif
                            </div>
                            <div class="gv-update-byline">
                                <strong>{{ $update->author?->name ?? __('admin.system') }}</strong>
                                <x-ui.badge :label="$authorBadge['label']" :tone="$authorBadge['tone']" />
                                <time>{{ ($update->published_at ?? $update->created_at)?->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}</time>
                            </div>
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
                                @include('filament.shared.attachment-chip', ['attachment' => $att, 'panel' => 'client'])
                            @endforeach
                        </div>
                    @endif

                    {{-- Inline Discussion Thread (Strictly Buyer-Visible Only) --}}
                    <div class="gv-inline-thread">
                        <div class="gv-inline-thread-title">
                            <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="gv-icon-sm" />
                            <span>{{ __('client.comments_count_heading', ['count' => $update->comments->count()]) }}</span>
                        </div>

                        @if ($update->comments->isNotEmpty())
                            <div class="gv-inline-comment-list">
                                @foreach ($update->comments as $comment)
                                    @php
                                        $cBadge = $roleBadges[$comment->author_id] ?? ['label' => __('client.role_badge_admin_gavreka'), 'tone' => 'warning'];
                                    @endphp
                                    <div class="gv-comment-item gv-comment-compact {{ $comment->resolved_at ? 'gv-comment-resolved' : '' }}">
                                        <header class="gv-comment-head">
                                            <div class="gv-comment-author">
                                                <strong>{{ $comment->author?->name ?? __('admin.system') }}</strong>
                                                <x-ui.badge :label="$cBadge['label']" :tone="$cBadge['tone']" />
                                                @if ($comment->is_revision_request)
                                                    <x-ui.badge :label="__('client.revision_request_badge')" tone="danger" icon="heroicon-o-arrow-path" />
                                                @endif
                                                @if ($comment->resolved_at)
                                                    <x-ui.badge :label="__('client.comment_resolved_badge')" tone="success" icon="heroicon-o-check-circle" />
                                                @endif
                                            </div>
                                            <div class="gv-comment-time">
                                                <time>{{ $comment->created_at?->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}</time>
                                                @if ($comment->edited_at)
                                                    <span class="gv-edited-tag">({{ __('client.edited_label') }})</span>
                                                @endif
                                                @if ($comment->canBeEditedBy($buyer))
                                                    <x-filament::button
                                                        wire:click="mountAction('editBuyerComment', { comment: '{{ $comment->id }}' })"
                                                        size="xs"
                                                        color="gray"
                                                        outlined
                                                        icon="heroicon-o-pencil-square"
                                                    >
                                                        {{ __('admin.edit') }}
                                                    </x-filament::button>
                                                @endif
                                            </div>
                                        </header>
                                        <div class="gv-comment-body">{{ $comment->body }}</div>
                                        @if ($comment->attachments->isNotEmpty())
                                            <div class="gv-attachment-grid">
                                                @foreach ($comment->attachments as $att)
                                                    @include('filament.shared.attachment-chip', ['attachment' => $att, 'panel' => 'client'])
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        {{-- Inline Comment Form right below this progress item --}}
                        <form
                            wire:submit="submitInlineComment('{{ $update->id }}')"
                            class="gv-inline-comment-form"
                            novalidate
                        >
                            <textarea
                                wire:model="inlineCommentBody.{{ $update->id }}"
                                rows="2"
                                maxlength="10000"
                                class="gv-native-textarea"
                                placeholder="{{ __('client.buyer_comment_placeholder') }}"
                                aria-label="{{ __('client.buyer_comment_placeholder') }}"
                            ></textarea>
                            @error('inlineCommentBody.'.$update->id)
                                <p class="gv-field-error">{{ $message }}</p>
                            @enderror

                            <div class="gv-inline-comment-controls">
                                <div class="gv-inline-comment-left">
                                    <label class="gv-inline-file-label">
                                        <x-filament::icon icon="heroicon-o-paper-clip" class="gv-icon-sm" />
                                        <span>{{ __('client.attach_files_short') }}</span>
                                        <input
                                            type="file"
                                            wire:model="inlineCommentFiles.{{ $update->id }}"
                                            multiple
                                            accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"
                                            class="gv-sr-file-input"
                                        />
                                    </label>
                                    <label class="gv-inline-revision-check">
                                        <input
                                            type="checkbox"
                                            wire:model="inlineCommentRevision.{{ $update->id }}"
                                            class="fi-checkbox-input"
                                        />
                                        <span>{{ __('client.mark_as_revision_request') }}</span>
                                    </label>
                                </div>
                                <x-filament::button
                                    type="submit"
                                    size="xs"
                                    color="primary"
                                    icon="heroicon-o-paper-airplane"
                                >
                                    {{ __('client.send_comment') }}
                                </x-filament::button>
                            </div>
                            <p class="gv-inline-upload-hint">
                                {{ __('client.attachments_buyer_help', ['max' => $maxUploadLabel]) }}
                                @if (! empty($inlineCommentFiles[$update->id] ?? []))
                                    · <strong>{{ __('client.selected_files_count', ['count' => count((array) $inlineCommentFiles[$update->id])]) }}</strong>
                                @endif
                            </p>
                            @error('inlineCommentFiles.'.$update->id)
                                <p class="gv-field-error">{{ $message }}</p>
                            @enderror
                            @error('inlineCommentFiles.'.$update->id.'.*')
                                <p class="gv-field-error">{{ $message }}</p>
                            @enderror
                        </form>
                    </div>
                </article>
            @empty
                <div class="gv-empty"><p>{{ __('client.no_progress_updates_yet') }}</p></div>
            @endforelse
        </div>
    </section>
</div>
