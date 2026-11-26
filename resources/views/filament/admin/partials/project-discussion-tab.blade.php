@php
    use App\Models\ClientMilestone;
    use App\Models\ClientProgressUpdate;

    $record = $d['record'];
    $publicComments = $d['publicComments'];
    $internalNotes = $d['internalNotes'];
    $revisions = $d['revisions'];
    $roleBadges = $d['authorRoleBadges'];
    $currentUser = $d['currentUser'];
    $quotaReached = $record->revision_limit !== null && $record->revision_count >= $record->revision_limit;
@endphp

<div class="gv-stack">
    {{-- Area 1: Project Discussion (Visible to Buyer) --}}
    <section class="gv-card">
        <header class="gv-card-header">
            <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="gv-card-icon" />
            <div>
                <h2>{{ __('client.public_discussion_heading') }}</h2>
                <p>{{ __('client.public_discussion_desc') }}</p>
            </div>
            <div class="gv-inline-actions">
                <x-ui.badge :label="__('client.visible_to_buyer_badge')" tone="info" icon="heroicon-o-eye" />
                @if ($d['canCommentProgress'])
                    <x-filament::button
                        wire:click="mountAction('postProjectComment')"
                        size="sm"
                        color="primary"
                        icon="heroicon-o-chat-bubble-left-ellipsis"
                    >
                        {{ __('client.add_project_comment') }}
                    </x-filament::button>
                @endif
            </div>
        </header>
        <div class="gv-card-body gv-stack">
            @forelse ($publicComments as $comment)
                @php
                    $badge = $roleBadges[$comment->author_id] ?? ['label' => __('client.role_badge_admin_gavreka'), 'tone' => 'warning'];
                    $targetLabel = match (true) {
                        $comment->commentable instanceof ClientProgressUpdate => __('client.comment_on_update', ['title' => $comment->commentable->title]),
                        $comment->commentable instanceof ClientMilestone => __('client.comment_on_milestone', ['title' => $comment->commentable->title]),
                        default => __('client.comment_on_project'),
                    };
                    $targetType = match (true) {
                        $comment->commentable instanceof ClientProgressUpdate => 'update',
                        $comment->commentable instanceof ClientMilestone => 'milestone',
                        default => 'project',
                    };
                @endphp
                <article class="gv-comment-item {{ $comment->resolved_at ? 'gv-comment-resolved' : '' }}">
                    <header class="gv-comment-head">
                        <div class="gv-comment-author">
                            <strong>{{ $comment->author?->name ?? __('admin.system') }}</strong>
                            <x-ui.badge :label="$badge['label']" :tone="$badge['tone']" />
                            <span class="gv-comment-context">{{ $targetLabel }}</span>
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
                        </div>
                    </header>

                    <div class="gv-comment-body">{{ $comment->body }}</div>

                    @if ($comment->attachments->isNotEmpty())
                        <div class="gv-attachment-grid">
                            @foreach ($comment->attachments as $att)
                                @include('filament.shared.attachment-chip', ['attachment' => $att, 'panel' => 'admin'])
                            @endforeach
                        </div>
                    @endif

                    <footer class="gv-comment-footer">
                        <div class="gv-page-note">
                            @if ($comment->resolved_at)
                                {{ __('client.resolved_by_meta', [
                                    'name' => $comment->resolver?->name ?? __('admin.system'),
                                    'time' => $comment->resolved_at->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']),
                                ]) }}
                            @endif
                        </div>
                        <div class="gv-inline-actions">
                            @if ($d['canCommentProgress'])
                                <x-filament::button
                                    wire:click="mountAction('postProjectComment', { target_type: '{{ $targetType }}', target_id: '{{ $comment->commentable_id }}' })"
                                    size="xs"
                                    color="gray"
                                    outlined
                                    icon="heroicon-o-arrow-uturn-left"
                                >
                                    {{ __('client.reply_comment') }}
                                </x-filament::button>
                            @endif
                            @if ($d['canCommentProgress'] && $comment->canBeEditedBy($currentUser))
                                <x-filament::button
                                    wire:click="mountAction('editComment', { comment: '{{ $comment->id }}' })"
                                    size="xs"
                                    color="gray"
                                    outlined
                                    icon="heroicon-o-pencil-square"
                                >
                                    {{ __('admin.edit') }}
                                </x-filament::button>
                            @endif
                            @if (($d['canUpdateProgress'] || $d['canCommentProgress']) && $comment->resolved_at === null)
                                <x-filament::button
                                    wire:click="mountAction('resolveComment', { comment: '{{ $comment->id }}' })"
                                    size="xs"
                                    color="success"
                                    outlined
                                    icon="heroicon-o-check-circle"
                                >
                                    {{ __('client.mark_resolved') }}
                                </x-filament::button>
                            @endif
                        </div>
                    </footer>
                </article>
            @empty
                <div class="gv-empty">
                    <p>{{ __('client.no_public_comments_yet') }}</p>
                </div>
            @endforelse
        </div>
    </section>

    {{-- Area 2: Internal Team Notes (Strictly Private & Permission-Gated) --}}
    @if ($d['canViewInternalNotes'])
        <section class="gv-card gv-internal-card gv-internal-thread-card">
            <header class="gv-card-header">
                <x-filament::icon icon="heroicon-o-lock-closed" class="gv-card-icon" />
                <div>
                    <h2>{{ __('client.internal_team_notes_heading') }}</h2>
                    <p>{{ __('client.internal_team_notes_desc') }}</p>
                </div>
                <div class="gv-inline-actions">
                    <x-ui.badge
                        :label="__('client.internal_private_banner_badge')"
                        tone="warning"
                        icon="heroicon-o-lock-closed"
                    />
                    @if ($d['canPostInternalNote'])
                        <x-filament::button
                            wire:click="mountAction('postInternalNote')"
                            size="sm"
                            color="warning"
                            icon="heroicon-o-lock-closed"
                        >
                            {{ __('client.add_internal_note') }}
                        </x-filament::button>
                    @endif
                </div>
            </header>
            <div class="gv-card-body gv-stack">
                <div class="gv-notice gv-notice-warning" role="note">
                    <x-filament::icon icon="heroicon-o-lock-closed" class="gv-notice-icon" />
                    <div>
                        <strong>{{ __('client.internal_private_banner_badge') }}</strong>
                        <p>{{ __('client.internal_private_banner_copy') }}</p>
                    </div>
                </div>

                @forelse ($internalNotes as $note)
                    @php
                        $badge = $roleBadges[$note->author_id] ?? ['label' => __('client.role_badge_admin_gavreka'), 'tone' => 'warning'];
                    @endphp
                    <article class="gv-comment-item gv-comment-internal {{ $note->resolved_at ? 'gv-comment-resolved' : '' }}">
                        <header class="gv-comment-head">
                            <div class="gv-comment-author">
                                <strong>{{ $note->author?->name ?? __('admin.system') }}</strong>
                                <x-ui.badge :label="$badge['label']" :tone="$badge['tone']" />
                                <x-ui.badge :label="__('client.internal_only_badge')" tone="warning" icon="heroicon-o-lock-closed" />
                                @if ($note->resolved_at)
                                    <x-ui.badge :label="__('client.comment_resolved_badge')" tone="success" icon="heroicon-o-check-circle" />
                                @endif
                            </div>
                            <div class="gv-comment-time">
                                <time>{{ $note->created_at?->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}</time>
                                @if ($note->edited_at)
                                    <span class="gv-edited-tag">({{ __('client.edited_label') }})</span>
                                @endif
                            </div>
                        </header>

                        <div class="gv-comment-body">{{ $note->body }}</div>

                        @if ($note->attachments->isNotEmpty())
                            <div class="gv-attachment-grid">
                                @foreach ($note->attachments as $att)
                                    @include('filament.shared.attachment-chip', ['attachment' => $att, 'panel' => 'admin'])
                                @endforeach
                            </div>
                        @endif

                        <footer class="gv-comment-footer">
                            <div class="gv-page-note">
                                @if ($note->resolved_at)
                                    {{ __('client.resolved_by_meta', [
                                        'name' => $note->resolver?->name ?? __('admin.system'),
                                        'time' => $note->resolved_at->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']),
                                    ]) }}
                                @endif
                            </div>
                            <div class="gv-inline-actions">
                                @if ($d['canPostInternalNote'] && $note->canBeEditedBy($currentUser))
                                    <x-filament::button
                                        wire:click="mountAction('editComment', { comment: '{{ $note->id }}' })"
                                        size="xs"
                                        color="gray"
                                        outlined
                                        icon="heroicon-o-pencil-square"
                                    >
                                        {{ __('admin.edit') }}
                                    </x-filament::button>
                                @endif
                                @if ($d['canPostInternalNote'] && $note->resolved_at === null)
                                    <x-filament::button
                                        wire:click="mountAction('resolveComment', { comment: '{{ $note->id }}' })"
                                        size="xs"
                                        color="success"
                                        outlined
                                        icon="heroicon-o-check-circle"
                                    >
                                        {{ __('client.mark_resolved') }}
                                    </x-filament::button>
                                @endif
                            </div>
                        </footer>
                    </article>
                @empty
                    <div class="gv-empty">
                        <p>{{ __('client.no_internal_thread_notes_yet') }}</p>
                    </div>
                @endforelse
            </div>
        </section>
    @endif

    {{-- Area 3: Revision Rounds History --}}
    <section class="gv-card">
        <header class="gv-card-header">
            <x-filament::icon icon="heroicon-o-arrow-path" class="gv-card-icon" />
            <div>
                <h2>{{ __('client.revisions_history_heading') }}</h2>
                <p>{{ __('client.revisions_history_desc') }}</p>
            </div>
            <x-ui.badge
                :label="__('client.revision_counter_badge', [
                    'count' => $record->revision_count,
                    'limit' => $record->revision_limit !== null ? (string) $record->revision_limit : __('client.unlimited_placeholder'),
                ])"
                :tone="$quotaReached ? 'danger' : 'primary'"
                icon="heroicon-o-arrow-path"
            />
        </header>
        <div class="gv-card-body gv-flush">
            <div class="gv-table-scroll">
                <table class="gv-mini-table">
                    <thead>
                        <tr>
                            <th>{{ __('client.revision_round') }}</th>
                            <th>{{ __('client.revision_summary') }}</th>
                            <th>{{ __('client.requested_by') }}</th>
                            <th>{{ __('admin.status') }}</th>
                            @if ($d['canUpdateProgress'])
                                <th class="gv-num">{{ __('client.actions') }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($revisions as $revision)
                            <tr>
                                <td><span class="gv-code-pill">#{{ $revision->round_number }}</span></td>
                                <td>
                                    <strong>{{ $revision->summary }}</strong>
                                    @if ($revision->milestone)
                                        <small>{{ __('client.milestone') }}: {{ $revision->milestone->title }}</small>
                                    @endif
                                    @if (filled($revision->resolution_note))
                                        <small>{{ __('client.resolution_note') }}: {{ $revision->resolution_note }}</small>
                                    @endif
                                </td>
                                <td>
                                    {{ $revision->requester?->name ?? '—' }}
                                    <small>{{ $revision->created_at?->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}</small>
                                </td>
                                <td>
                                    @if ($revision->isResolved())
                                        <x-ui.badge :label="__('client.revision_status_resolved')" tone="success" icon="heroicon-o-check-circle" />
                                        <small>
                                            {{ $revision->resolver?->name ?? '—' }} ·
                                            {{ $revision->resolved_at?->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}
                                        </small>
                                    @else
                                        <x-ui.badge :label="__('client.revision_status_open')" tone="danger" icon="heroicon-o-clock" />
                                    @endif
                                </td>
                                @if ($d['canUpdateProgress'])
                                    <td class="gv-num">
                                        @if (! $revision->isResolved())
                                            <x-filament::button
                                                wire:click="mountAction('resolveRevision', { revision: '{{ $revision->id }}' })"
                                                size="xs"
                                                color="success"
                                                outlined
                                                icon="heroicon-o-check-circle"
                                            >
                                                {{ __('client.resolve_revision_btn') }}
                                            </x-filament::button>
                                        @else
                                            —
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $d['canUpdateProgress'] ? 5 : 4 }}" class="gv-empty">{{ __('client.no_revisions_yet') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>
