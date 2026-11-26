<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ClientPaymentTransaction extends BusinessModel
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_PAID,
        self::STATUS_FAILED,
        self::STATUS_EXPIRED,
        self::STATUS_CANCELLED,
        self::STATUS_REFUNDED,
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'raw_response_summary' => 'array',
        ];
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(ClientPaymentTerm::class, 'client_payment_term_id')->withTrashed();
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'payment_gateway_id')->withTrashed();
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by')->withTrashed();
    }

    public function webhookLogs(): HasMany
    {
        return $this->hasMany(ClientPaymentWebhookLog::class, 'client_payment_transaction_id')
            ->latest('received_at');
    }

    public function isSandbox(): bool
    {
        return $this->mode === PaymentGateway::MODE_SANDBOX;
    }

    public function isProduction(): bool
    {
        return $this->mode === PaymentGateway::MODE_PRODUCTION;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }
}
