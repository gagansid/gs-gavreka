<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class ClientProjectReview extends BusinessModel
{
    public const SUB_RATING_FIELDS = [
        'quality_rating',
        'communication_rating',
        'timeliness_rating',
        'transparency_rating',
    ];

    protected function casts(): array
    {
        return [
            'overall_rating' => 'integer',
            'quality_rating' => 'integer',
            'communication_rating' => 'integer',
            'timeliness_rating' => 'integer',
            'transparency_rating' => 'integer',
            'allow_public_display' => 'boolean',
            'is_approved_for_public' => 'boolean',
            'approved_at' => 'datetime',
            'admin_replied_at' => 'datetime',
            'locked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $review): void {
            $overall = (int) $review->overall_rating;
            if ($overall < 1 || $overall > 5) {
                throw ValidationException::withMessages([
                    'overall_rating' => __('client.review_rating_range'),
                ]);
            }

            foreach (self::SUB_RATING_FIELDS as $field) {
                $val = $review->{$field};
                if ($val !== null && ((int) $val < 1 || (int) $val > 5)) {
                    throw ValidationException::withMessages([
                        $field => __('client.review_rating_range'),
                    ]);
                }
            }

            // Hard persistence invariant: never allow public testimonial approval without explicit buyer consent.
            if ($review->is_approved_for_public && ! $review->allow_public_display) {
                throw ValidationException::withMessages([
                    'is_approved_for_public' => __('client.review_consent_required_for_approval'),
                ]);
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id')->withTrashed();
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->buyer();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    public function adminReplier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_replied_by')->withTrashed();
    }

    public function scopeForInternalUser(Builder $query, ?User $user): Builder
    {
        if (
            ! $user
            || ! $user->is_active
            || $user->trashed()
            || ! $user->can('dashboard.access')
            || ! $user->can('client_reviews.view')
        ) {
            return $query->whereRaw('1 = 0');
        }

        if (! $user->can('client_reviews.view_all')) {
            $query->whereHas('project.assignees', fn (Builder $a) => $a->whereKey($user->id));
        }

        return $query;
    }

    public function scopePubliclyApproved(Builder $query): Builder
    {
        return $query
            ->where('allow_public_display', true)
            ->where('is_approved_for_public', true)
            ->whereNotNull('public_comment');
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function isApprovedForPublicDisplay(): bool
    {
        return $this->allow_public_display && $this->is_approved_for_public;
    }

    public function hasAdminReply(): bool
    {
        return filled($this->admin_reply);
    }

    public function resolvedDisplayName(): string
    {
        if (filled($this->display_name)) {
            return (string) $this->display_name;
        }

        return (string) ($this->buyer?->name ?? '—');
    }
}
