<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class ClientPaymentSubmission extends BusinessModel
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected function casts(): array
    {
        return [
            'transfer_amount' => 'integer',
            'transfer_date' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (self $submission): void {
            if ($submission->isForceDeleting()) {
                foreach ($submission->attachments()->withTrashed()->get() as $attachment) {
                    $attachment->forceDelete();
                }
            }
        });
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(ClientPaymentTerm::class, 'client_payment_term_id')->withTrashed();
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'payment_gateway_id')->withTrashed();
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(ClientAttachment::class, 'attachable')
            ->latest('created_at');
    }

    public function isPending(): bool
    {
        return $this->review_status === self::STATUS_PENDING;
    }
}
