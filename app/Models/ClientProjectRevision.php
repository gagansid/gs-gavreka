<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientProjectRevision extends BusinessModel
{
    protected function casts(): array
    {
        return [
            'round_number' => 'integer',
            'resolved_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(ClientMilestone::class, 'client_milestone_id');
    }

    public function sourceComment(): BelongsTo
    {
        return $this->belongsTo(ClientProgressComment::class, 'source_comment_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by')->withTrashed();
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by')->withTrashed();
    }

    public function isResolved(): bool
    {
        return $this->resolved_at !== null;
    }
}
