<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientInvitation extends BusinessModel
{
    public const DELIVERY_PENDING = 'pending';

    public const DELIVERY_QUEUED = 'queued';

    public const DELIVERY_SENT = 'sent';

    public const DELIVERY_FAILED = 'failed';

    public const DELIVERY_UNAVAILABLE = 'unavailable';

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'is_existing_buyer' => 'boolean',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
            'assigned_handler_ids' => 'array',
        ];
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(ClientInvitationStatus::class, 'invitation_status_id');
    }

    public function buyerProfile(): BelongsTo
    {
        return $this->belongsTo(BuyerProfile::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id')->withTrashed();
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by')->withTrashed();
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by')->withTrashed();
    }

    public function isExpired(): bool
    {
        return $this->status?->code === 'expired'
            || ($this->accepted_at === null && $this->revoked_at === null && $this->expires_at !== null && $this->expires_at->isPast());
    }

    public function isUsable(): bool
    {
        if (
            $this->status?->code !== 'pending'
            || $this->accepted_at !== null
            || $this->revoked_at !== null
            || $this->expires_at === null
            || ! $this->expires_at->isFuture()
        ) {
            return false;
        }

        if (filled($this->client_project_id)) {
            $project = $this->project;
            if (! $project || $project->trashed() || $project->status?->code === 'cancelled') {
                return false;
            }
        }

        return true;
    }

    public function effectiveStatusCode(): string
    {
        if ($this->revoked_at !== null || $this->status?->code === 'revoked') {
            return 'revoked';
        }
        if ($this->accepted_at !== null || $this->status?->code === 'accepted') {
            return 'accepted';
        }
        if ($this->isExpired()) {
            return 'expired';
        }

        return $this->status?->code ?? 'pending';
    }

    public function canResend(): bool
    {
        return $this->accepted_at === null
            && $this->revoked_at === null
            && in_array($this->status?->code, ['pending', 'expired'], true);
    }

    public function canRevoke(): bool
    {
        return $this->accepted_at === null
            && $this->revoked_at === null
            && in_array($this->status?->code, ['pending', 'expired'], true);
    }
}
