@php
    $review = $d['buyerReview'];
    $isCompleted = (bool) $d['isCompletedForReview'];
    $subCriteria = [
        'reviewQuality' => ['field' => 'quality_rating', 'label' => __('client.quality_rating')],
        'reviewCommunication' => ['field' => 'communication_rating', 'label' => __('client.communication_rating')],
        'reviewTimeliness' => ['field' => 'timeliness_rating', 'label' => __('client.timeliness_rating')],
        'reviewTransparency' => ['field' => 'transparency_rating', 'label' => __('client.transparency_rating')],
    ];
@endphp

<div class="gv-stack">
    <section class="gv-card">
        <header class="gv-card-header">
            <x-filament::icon icon="heroicon-o-star" class="gv-card-icon" />
            <div>
                <h2>{{ __('client.tab_reviews') }}</h2>
                <p>{{ __('client.buyer_review_tab_desc') }}</p>
            </div>
            @if ($review && $review->isLocked())
                <x-ui.badge :label="__('client.review_locked_badge')" tone="success" icon="heroicon-o-lock-closed" />
            @elseif ($review)
                <x-ui.badge :label="__('client.review_submitted_badge')" tone="info" icon="heroicon-o-check-circle" />
            @endif
        </header>

        <div class="gv-card-body gv-stack">
            @if (! $isCompleted)
                <div class="gv-notice gv-notice-info" role="status">
                    <x-filament::icon icon="heroicon-o-information-circle" class="gv-notice-icon" />
                    <div>
                        <strong>{{ __('client.review_not_ready_title') }}</strong>
                        <p>{{ __('client.review_available_when_completed') }}</p>
                    </div>
                </div>
            @elseif ($review && $review->isLocked())
                <div class="gv-notice gv-notice-info" role="status">
                    <x-filament::icon icon="heroicon-o-lock-closed" class="gv-notice-icon" />
                    <div>
                        <strong>{{ __('client.review_locked_notice_title') }}</strong>
                        <p>{{ __('client.review_locked_after_approval') }}</p>
                    </div>
                </div>

                <div class="gv-review-meta-row">
                    <div>
                        <span class="gv-page-note">{{ __('client.overall_rating') }}</span>
                        <div class="gv-star-readonly" aria-label="{{ $review->overall_rating }} / 5">
                            @for ($s = 1; $s <= 5; $s++)
                                <span class="{{ $s <= $review->overall_rating ? 'gv-star-filled' : 'gv-star-empty' }}" aria-hidden="true">★</span>
                            @endfor
                            <strong>{{ $review->overall_rating }} / 5</strong>
                        </div>
                    </div>
                    <div class="gv-workspace-meta-badges">
                        <x-ui.badge
                            :label="$review->allow_public_display ? __('client.consent_granted') : __('client.consent_private_only')"
                            :tone="$review->allow_public_display ? 'info' : 'gray'"
                        />
                        @if ($review->isApprovedForPublicDisplay())
                            <x-ui.badge :label="__('client.review_status_published')" tone="success" icon="heroicon-o-check-badge" />
                        @endif
                    </div>
                </div>

                <div class="gv-review-sub-grid">
                    @foreach ($subCriteria as $prop => $info)
                        <div class="gv-review-sub-cell">
                            <span>{{ $info['label'] }}</span>
                            <strong>{{ $review->{$info['field']} ? '★ '.$review->{$info['field']}.' / 5' : '—' }}</strong>
                        </div>
                    @endforeach
                </div>

                @if (filled($review->public_comment))
                    <div class="gv-review-box">
                        <h4>{{ __('client.public_comment') }}</h4>
                        <p class="gv-prose-plain">{{ $review->public_comment }}</p>
                    </div>
                @endif

                @if (filled($review->private_feedback))
                    <div class="gv-review-private-box">
                        <div class="gv-review-private-head">
                            <x-filament::icon icon="heroicon-o-lock-closed" class="gv-icon-sm" />
                            <strong>{{ __('client.private_feedback') }}</strong>
                        </div>
                        <p class="gv-prose-plain">{{ $review->private_feedback }}</p>
                    </div>
                @endif
            @else
                <form wire:submit="submitBuyerReview" novalidate class="gv-stack">
                    @error('review')
                        <div class="gv-notice gv-notice-danger" role="alert">
                            <x-filament::icon icon="heroicon-o-exclamation-circle" class="gv-notice-icon" />
                            <div><p>{{ $message }}</p></div>
                        </div>
                    @enderror

                    {{-- Overall Rating (Accessible Keyboard Radiogroup 1-5) --}}
                    <fieldset class="gv-review-fieldset">
                        <legend class="gv-review-legend">
                            {{ __('client.overall_rating') }} <span class="gv-required-mark" aria-hidden="true">*</span>
                        </legend>
                        <div class="gv-star-picker" role="radiogroup" aria-label="{{ __('client.overall_rating') }}">
                            @for ($star = 1; $star <= 5; $star++)
                                <label class="gv-star-option {{ $reviewOverall >= $star ? 'gv-star-active' : '' }}">
                                    <input
                                        type="radio"
                                        name="review_overall"
                                        value="{{ $star }}"
                                        wire:model.live="reviewOverall"
                                        class="fi-sr-only"
                                    />
                                    <span class="gv-star-glyph" aria-hidden="true">★</span>
                                    <span class="fi-sr-only">{{ __('client.star_rating_option', ['count' => $star]) }}</span>
                                </label>
                            @endfor
                            <span class="gv-star-value-label">
                                {{ $reviewOverall > 0 ? $reviewOverall.' / 5' : __('client.select_star_prompt') }}
                            </span>
                        </div>
                        @error('reviewOverall')
                            <p class="gv-field-error">{{ $message }}</p>
                        @enderror
                    </fieldset>

                    {{-- 4 Optional Sub-Criteria --}}
                    <div class="gv-review-sub-form-grid">
                        @foreach ($subCriteria as $prop => $info)
                            <fieldset class="gv-review-sub-fieldset">
                                <legend class="gv-review-sub-legend">{{ $info['label'] }}</legend>
                                <div class="gv-star-picker gv-star-picker-sm" role="radiogroup" aria-label="{{ $info['label'] }}">
                                    @for ($star = 1; $star <= 5; $star++)
                                        <label class="gv-star-option {{ $this->{$prop} >= $star ? 'gv-star-active' : '' }}">
                                            <input
                                                type="radio"
                                                name="{{ $prop }}"
                                                value="{{ $star }}"
                                                wire:model.live="{{ $prop }}"
                                                class="fi-sr-only"
                                            />
                                            <span class="gv-star-glyph" aria-hidden="true">★</span>
                                            <span class="fi-sr-only">{{ __('client.star_rating_option', ['count' => $star]) }}</span>
                                        </label>
                                    @endfor
                                    <span class="gv-star-value-label">{{ $this->{$prop} > 0 ? $this->{$prop}.'/5' : '—' }}</span>
                                </div>
                                @error($prop)
                                    <p class="gv-field-error">{{ $message }}</p>
                                @enderror
                            </fieldset>
                        @endforeach
                    </div>

                    {{-- Public Comment --}}
                    <div class="gv-field-group">
                        <label for="gv-review-public-comment" class="gv-field-label">{{ __('client.public_comment') }}</label>
                        <textarea
                            id="gv-review-public-comment"
                            wire:model.defer="reviewPublicComment"
                            rows="4"
                            maxlength="4000"
                            placeholder="{{ __('client.public_comment_placeholder') }}"
                            class="gv-textarea"
                        ></textarea>
                        @error('reviewPublicComment')
                            <p class="gv-field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Private Internal Feedback --}}
                    <div class="gv-field-group">
                        <label for="gv-review-private-feedback" class="gv-field-label">
                            {{ __('client.private_feedback') }}
                            <x-ui.badge :label="__('client.private_feedback_never_public_badge')" tone="gray" icon="heroicon-o-lock-closed" />
                        </label>
                        <textarea
                            id="gv-review-private-feedback"
                            wire:model.defer="reviewPrivateFeedback"
                            rows="3"
                            maxlength="4000"
                            placeholder="{{ __('client.private_feedback_placeholder') }}"
                            class="gv-textarea"
                        ></textarea>
                        <p class="gv-page-note">{{ __('client.private_feedback_help') }}</p>
                        @error('reviewPrivateFeedback')
                            <p class="gv-field-error">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Explicit Consent Checkbox --}}
                    <div class="gv-consent-box">
                        <label class="gv-consent-label">
                            <input
                                type="checkbox"
                                wire:model.live="reviewAllowPublic"
                                class="fi-checkbox-input"
                            />
                            <span>
                                <strong>{{ __('client.allow_public_display_label') }}</strong>
                                <small>{{ __('client.allow_public_display_help') }}</small>
                            </span>
                        </label>

                        @if ($reviewAllowPublic)
                            <div class="gv-review-identity-grid">
                                <div class="gv-field-group">
                                    <label for="gv-review-display-name" class="gv-field-label">{{ __('client.display_name') }}</label>
                                    <input
                                        id="gv-review-display-name"
                                        type="text"
                                        wire:model.defer="reviewDisplayName"
                                        maxlength="150"
                                        class="gv-text-input"
                                    />
                                    @error('reviewDisplayName')
                                        <p class="gv-field-error">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div class="gv-field-group">
                                    <label for="gv-review-display-role" class="gv-field-label">{{ __('client.display_role') }}</label>
                                    <input
                                        id="gv-review-display-role"
                                        type="text"
                                        wire:model.defer="reviewDisplayRole"
                                        maxlength="150"
                                        placeholder="{{ __('client.display_role_placeholder') }}"
                                        class="gv-text-input"
                                    />
                                    @error('reviewDisplayRole')
                                        <p class="gv-field-error">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="gv-inline-actions" style="justify-content: flex-end;">
                        <x-filament::button type="submit" size="sm" color="primary" icon="heroicon-o-check">
                            {{ $review ? __('client.update_review_btn') : __('client.submit_review_btn') }}
                        </x-filament::button>
                    </div>
                </form>
            @endif

            {{-- Official Gavreka Reply --}}
            @if ($review && $review->hasAdminReply())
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
        </div>
    </section>
</div>
