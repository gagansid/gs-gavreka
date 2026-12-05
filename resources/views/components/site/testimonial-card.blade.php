@props(['testimonial', 'showProjectLink' => true])
@php
    $initials = collect(preg_split('/\s+/u', trim((string) $testimonial->display_name)) ?: [])
        ->filter()
        ->take(2)
        ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
@endphp
<article class="testimonial-card">
    <div class="testimonial-head">
        <div class="testimonial-stars" role="img" aria-label="{{ __('site.testimonial_rating_label', ['rating' => $testimonial->rating]) }}">
            @for ($star = 1; $star <= 5; $star++)
                <x-site.icon name="star" @class(['testimonial-star', 'is-filled' => $star <= $testimonial->rating]) />
            @endfor
            <span class="testimonial-score">{{ $testimonial->rating }}/5</span>
        </div>
        <x-site.badge tone="brand">{{ __('site.testimonial_verified_client') }}</x-site.badge>
    </div>

    <blockquote class="testimonial-quote">
        <p>“{{ $testimonial->comment }}”</p>
    </blockquote>

    @if ($testimonial->admin_reply)
        <div class="testimonial-reply">
            <span class="testimonial-reply-label">{{ __('site.testimonial_reply_label') }}</span>
            <p>{{ $testimonial->admin_reply }}</p>
        </div>
    @endif

    <footer class="testimonial-footer">
        <div class="testimonial-author">
            <span class="avatar avatar-md" aria-hidden="true">{{ $initials !== '' ? $initials : 'K' }}</span>
            <div class="testimonial-author-text">
                <strong>{{ $testimonial->display_name }}</strong>
                @if ($testimonial->display_role)
                    <span>{{ $testimonial->display_role }}</span>
                @endif
            </div>
        </div>
        @if ($showProjectLink && $testimonial->portfolio_url && $testimonial->portfolio_title)
            <a class="testimonial-link" href="{{ $testimonial->portfolio_url }}">
                <span>{{ $testimonial->portfolio_title }}</span>
                <x-site.icon name="arrow-up-right" />
            </a>
        @endif
    </footer>
</article>
