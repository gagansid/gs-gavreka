<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientProjectEstimationNote extends BusinessModel
{
    public const KIND_BUYER_REQUEST = 'buyer_request';

    public const KIND_ADMIN_REPLY = 'admin_reply';

    public const KINDS = [
        self::KIND_BUYER_REQUEST,
        self::KIND_ADMIN_REPLY,
    ];

    protected function casts(): array
    {
        return [
            'amount_snapshot' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    public function isBuyerRequest(): bool
    {
        return $this->kind === self::KIND_BUYER_REQUEST;
    }

    public function isAdminReply(): bool
    {
        return $this->kind === self::KIND_ADMIN_REPLY;
    }
}
