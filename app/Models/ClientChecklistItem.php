<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

class ClientChecklistItem extends BusinessModel
{
    public const BUYER_CHECK_PENDING = 'pending';

    public const BUYER_CHECK_VERIFIED = 'verified';

    public const BUYER_CHECK_NEEDS_REVISION = 'needs_revision';

    public const BUYER_CHECK_STATUSES = [
        self::BUYER_CHECK_PENDING,
        self::BUYER_CHECK_VERIFIED,
        self::BUYER_CHECK_NEEDS_REVISION,
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_completed' => 'boolean',
            'completed_at' => 'datetime',
            'buyer_checked_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $item): void {
            $item->sort_order = max(0, (int) ($item->sort_order ?? 0));
            $item->buyer_check_status = $item->buyer_check_status ?: self::BUYER_CHECK_PENDING;

            if (! in_array($item->buyer_check_status, self::BUYER_CHECK_STATUSES, true)) {
                throw ValidationException::withMessages(['buyer_check_status' => __('client.buyer_check_status_invalid')]);
            }

            if (! $item->is_completed && $item->buyer_check_status !== self::BUYER_CHECK_PENDING) {
                throw ValidationException::withMessages(['buyer_check_status' => __('client.checklist_must_be_completed_first')]);
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(ClientMilestone::class, 'client_milestone_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id')->withTrashed();
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by')->withTrashed();
    }

    public function buyerChecker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_checked_by')->withTrashed();
    }

    public function isVerifiedByBuyer(): bool
    {
        return $this->is_completed && $this->buyer_check_status === self::BUYER_CHECK_VERIFIED;
    }

    public function needsRevision(): bool
    {
        return $this->buyer_check_status === self::BUYER_CHECK_NEEDS_REVISION;
    }

    public function isAwaitingBuyerCheck(): bool
    {
        return $this->is_completed && $this->buyer_check_status === self::BUYER_CHECK_PENDING;
    }
}
