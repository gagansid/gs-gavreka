<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientProjectBuyer extends BusinessModel
{
    protected function casts(): array
    {
        return [
            'is_primary_buyer' => 'boolean',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function invitation(): BelongsTo
    {
        return $this->belongsTo(ClientInvitation::class, 'invitation_id');
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by')->withTrashed();
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by')->withTrashed();
    }

    public function isActiveAccess(): bool
    {
        return $this->accepted_at !== null && $this->revoked_at === null && ! $this->trashed();
    }
}
