<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only technical log of payment gateway webhook attempts.
 * Never stores secrets or raw unredacted credentials.
 */
class ClientPaymentWebhookLog extends Model
{
    use HasUuids;

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_IGNORED_DUPLICATE = 'ignored_duplicate';

    public const STATUS_REJECTED_SIGNATURE = 'rejected_signature';

    public const STATUS_REJECTED_MISMATCH = 'rejected_mismatch';

    public const STATUS_FAILED = 'failed';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'signature_valid' => 'boolean',
            'http_status' => 'integer',
            'sanitized_payload' => 'array',
            'received_at' => 'datetime',
        ];
    }

    public function gateway(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'payment_gateway_id')->withTrashed();
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(ClientPaymentTransaction::class, 'client_payment_transaction_id')->withTrashed();
    }
}
