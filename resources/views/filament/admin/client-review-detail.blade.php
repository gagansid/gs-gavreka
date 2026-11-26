@php
    $subCriteria = [
        'quality_rating' => __('client.quality_rating'),
        'communication_rating' => __('client.communication_rating'),
        'timeliness_rating' => __('client.timeliness_rating'),
        'transparency_rating' => __('client.transparency_rating'),
    ];
@endphp

<div class="gv-stack">
    <div class="gv-review-meta-row">
        <div>
            <strong>{{ $review->buyer?->name ?? '—' }}</strong>
            @if (filled($review->display_name) && $review->display_name !== $review->buyer?->name)
                <span class="gv-page-note">({{ __('client.display_name') }}: {{ $review->display_name }})</span>
            @endif
            @if (filled($review->display_role))
                <p class="gv-page-note">{{ $review->display_role }}</p>
            @endif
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
                        · {{ $review->admin_replied_at->timezone($zone)->translatedFormat($dateTimeFormat) }}
                    @endif
                </span>
            </div>
            <p class="gv-prose-plain">{{ $review->admin_reply }}</p>
        </div>
    @endif
</div>
