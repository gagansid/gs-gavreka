@php
    $reviews = $d['reviews'];
    $record = $d['record'];
    $subCriteria = [
        'quality_rating' => __('client.quality_rating'),
        'communication_rating' => __('client.communication_rating'),
        'timeliness_rating' => __('client.timeliness_rating'),
        'transparency_rating' => __('client.transparency_rating'),
    ];
@endphp

<div class="gv-stack">
    <section class="gv-card">
        <header class="gv-card-header">
            <x-filament::icon icon="heroicon-o-star" class="gv-card-icon" />
            <div>
                <h2>{{ __('client.tab_reviews') }}</h2>
                <p>{{ __('client.admin_reviews_tab_desc') }}</p>
            </div>
            @if ($reviews->isNotEmpty())
                <x-ui.badge
                    :label="'★ '.number_format((float) $reviews->avg('overall_rating'), 1).' / 5 ('.$reviews->count().')'"
                    tone="success"
                />
            @endif
        </header>

        <div class="gv-card-body gv-stack">
            @forelse ($reviews as $review)
                <article class="gv-review-card">
                    <div class="gv-review-meta-row">
                        <div>
                            <strong>{{ $review->buyer?->name ?? '—' }}</strong>
                            @if (filled($review->display_name) && $review->display_name !== $review->buyer?->name)
                                <span class="gv-page-note">({{ __('client.display_name') }}: {{ $review->display_name }})</span>
                            @endif
                            <p class="gv-page-note">
                                @if (filled($review->display_role))
                                    {{ $review->display_role }} ·
                                @endif
                                {{ $review->created_at?->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}
                            </p>
                        </div>
                        <div class="gv-workspace-meta-badges">
                            <x-ui.badge
                                :label="'★ '.$review->overall_rating.' / 5'"
                                :tone="$review->overall_rating >= 4 ? 'success' : ($review->overall_rating === 3 ? 'warning' : 'danger')"
                            />
                            <x-ui.badge
                                :label="$review->allow_public_display ? __('client.consent_granted') : __('client.consent_private_only')"
                                :tone="$review->allow_public_display ? 'info' : 'gray'"
                            />
                            @if ($review->isApprovedForPublicDisplay())
                                <x-ui.badge :label="__('client.review_status_published')" tone="success" icon="heroicon-o-check-badge" />
                            @elseif ($review->allow_public_display)
                                <x-ui.badge :label="__('client.review_status_pending_moderation')" tone="warning" icon="heroicon-o-clock" />
                            @endif
                            @if ($review->isLocked())
                                <x-ui.badge :label="__('client.review_locked_badge')" tone="gray" icon="heroicon-o-lock-closed" />
                            @endif
                        </div>
                    </div>

                    <div class="gv-review-sub-grid">
                        @foreach ($subCriteria as $field => $label)
                            <div class="gv-review-sub-cell">
                                <span>{{ $label }}</span>
                                <strong>{{ $review->{$field} ? '★ '.$review->{$field}.' / 5' : '—' }}</strong>
                            </div>
                        @endforeach
                    </div>

                    <div class="gv-review-box">
                        <h4>{{ __('client.public_comment') }}</h4>
                        @if (filled($review->public_comment))
                            <p class="gv-prose-plain">{{ $review->public_comment }}</p>
                        @else
                            <p class="gv-page-note">{{ __('client.review_no_public_comment') }}</p>
                        @endif
                    </div>

                    @if (filled($review->private_feedback))
                        <div class="gv-review-private-box">
                            <div class="gv-review-private-head">
                                <x-filament::icon icon="heroicon-o-lock-closed" class="gv-icon-sm" />
                                <strong>{{ __('client.private_feedback_internal_heading') }}</strong>
                            </div>
                            <p class="gv-prose-plain">{{ $review->private_feedback }}</p>
                        </div>
                    @endif

                    @if ($review->hasAdminReply())
                        <div class="gv-review-reply-box">
                            <div class="gv-review-reply-head">
                                <strong>{{ __('client.official_gavreka_reply') }}</strong>
                                <span class="gv-page-note">
                                    {{ $review->adminReplier?->name ?? 'Gavreka' }}
                                    @if ($review->admin_replied_at)
                                        · {{ $review->admin_replied_at->timezone($d['zone'])->translatedFormat($d['dateTimeFormat']) }}
                                    @endif
                                </span>
                            </div>
                            <p class="gv-prose-plain">{{ $review->admin_reply }}</p>
                        </div>
                    @endif

                    @if ($d['canReplyReviews'] || $d['canModerateReviews'])
                        <div class="gv-inline-actions">
                            @if ($d['canReplyReviews'])
                                <x-filament::button
                                    wire:click="mountAction('replyReview', { review: '{{ $review->id }}' })"
                                    size="sm"
                                    color="primary"
                                    outlined
                                    icon="heroicon-o-chat-bubble-left-right"
                                >
                                    {{ $review->hasAdminReply() ? __('client.edit_reply_review_btn') : __('client.reply_review_btn') }}
                                </x-filament::button>
                            @endif

                            @if ($d['canModerateReviews'])
                                @if ($review->is_approved_for_public)
                                    <x-filament::button
                                        wire:click="mountAction('revokePublicReview', { review: '{{ $review->id }}' })"
                                        size="sm"
                                        color="warning"
                                        outlined
                                        icon="heroicon-o-eye-slash"
                                    >
                                        {{ __('client.revoke_public_review_btn') }}
                                    </x-filament::button>
                                @else
                                    <x-filament::button
                                        wire:click="mountAction('approvePublicReview', { review: '{{ $review->id }}' })"
                                        size="sm"
                                        color="success"
                                        :disabled="! $review->allow_public_display"
                                        :title="! $review->allow_public_display ? __('client.review_consent_required_tooltip') : ''"
                                        icon="heroicon-o-check-badge"
                                    >
                                        {{ __('client.approve_public_review_btn') }}
                                    </x-filament::button>
                                @endif

                                @if ($review->isLocked())
                                    <x-filament::button
                                        wire:click="mountAction('unlockReview', { review: '{{ $review->id }}' })"
                                        size="sm"
                                        color="gray"
                                        outlined
                                        icon="heroicon-o-lock-open"
                                    >
                                        {{ __('client.unlock_review_btn') }}
                                    </x-filament::button>
                                @endif
                            @endif
                        </div>
                    @endif
                </article>
            @empty
                <div class="gv-empty">
                    <p>
                        {{ $record->status?->code === 'completed'
                            ? __('client.admin_no_reviews_completed')
                            : __('client.admin_no_reviews_not_completed') }}
                    </p>
                </div>
            @endforelse
        </div>
    </section>
</div>
