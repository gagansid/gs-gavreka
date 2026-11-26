<div class="gv-stack" style="margin-bottom: 16px;">
    <header class="fi-header">
        <div class="fi-header-heading-ctn">
            @if ($breadcrumbs)
                <x-filament::breadcrumbs :breadcrumbs="$breadcrumbs" />
            @endif
            <h1 class="fi-header-heading">{{ $title }}</h1>
        </div>
    </header>

    <div class="gv-kpis">
        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('client.overall_rating') }}</span>
            <strong class="gv-kpi-value">
                @if ($stats['overall_avg'] !== null)
                    ★ {{ number_format($stats['overall_avg'], 1) }} <small>/ 5</small>
                @else
                    —
                @endif
            </strong>
            <span class="gv-kpi-meta">{{ __('client.reviews_total_count', ['count' => $stats['total']]) }}</span>
        </div>

        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('client.review_sub_averages_label') }}</span>
            <div class="gv-rating-sub-summary">
                <span><small>{{ __('client.quality_rating_short') }}</small> <strong>{{ $stats['quality_avg'] !== null ? number_format($stats['quality_avg'], 1) : '—' }}</strong></span>
                <span><small>{{ __('client.communication_rating_short') }}</small> <strong>{{ $stats['communication_avg'] !== null ? number_format($stats['communication_avg'], 1) : '—' }}</strong></span>
                <span><small>{{ __('client.timeliness_rating_short') }}</small> <strong>{{ $stats['timeliness_avg'] !== null ? number_format($stats['timeliness_avg'], 1) : '—' }}</strong></span>
                <span><small>{{ __('client.transparency_rating_short') }}</small> <strong>{{ $stats['transparency_avg'] !== null ? number_format($stats['transparency_avg'], 1) : '—' }}</strong></span>
            </div>
        </div>

        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('client.review_status_published') }}</span>
            <strong class="gv-kpi-value">{{ number_format($stats['approved_public']) }}</strong>
            <span class="gv-kpi-meta">{{ __('client.reviews_pending_moderation_meta', ['count' => $stats['pending_moderation']]) }}</span>
        </div>

        <div class="gv-kpi">
            <span class="gv-kpi-label">{{ __('client.review_replied_badge') }}</span>
            <strong class="gv-kpi-value">{{ number_format($stats['replied']) }}</strong>
            <span class="gv-kpi-meta">{{ __('client.reviews_of_total_meta', ['total' => $stats['total']]) }}</span>
        </div>
    </div>
</div>
