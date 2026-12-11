<?php

namespace App\Models;

use App\Contracts\Payable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class ClientPaymentTerm extends BusinessModel implements Payable
{
    public const PAID_MODE_PRODUCTION = 'production';

    public const PAID_MODE_SANDBOX = 'sandbox';

    public const PAID_MODE_MANUAL = 'manual';

    public const PAID_MODES = [
        self::PAID_MODE_PRODUCTION,
        self::PAID_MODE_SANDBOX,
        self::PAID_MODE_MANUAL,
    ];

    /** Set temporarily by ClientPaymentService when recording authorized refund transitions. */
    public bool $allowProtectedMutation = false;

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'percentage' => 'decimal:2',
            'amount' => 'integer',
            'issued_at' => 'datetime',
            'due_date' => 'date',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $term): void {
            if ($term->allowProtectedMutation) {
                return;
            }

            $originalStatusId = (string) $term->getRawOriginal('payment_status_id');
            $originalCode = ClientPaymentStatus::query()->whereKey($originalStatusId)->value('code');

            if ($originalCode === 'paid') {
                $lockedFields = [
                    'client_project_id', 'invoice_number', 'receipt_number', 'title',
                    'percentage', 'amount', 'currency', 'payment_status_id', 'paid_at', 'paid_mode',
                ];
                if ($term->isDirty($lockedFields)) {
                    throw ValidationException::withMessages([
                        'amount' => __('client.payment_term_paid_locked'),
                    ]);
                }
            }
        });

        static::deleting(function (self $term): void {
            $statusCode = $term->statusCode();
            if (in_array($statusCode, ['paid', 'refunded'], true) || $term->paid_at !== null) {
                throw ValidationException::withMessages([
                    'term' => __('client.payment_term_paid_delete_blocked'),
                ]);
            }

            if ($term->isForceDeleting()) {
                foreach ($term->submissions()->withTrashed()->get() as $submission) {
                    $submission->forceDelete();
                }
                foreach ($term->transactions()->withTrashed()->get() as $tx) {
                    $tx->forceDelete();
                }
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id')->withTrashed();
    }

    public function milestone(): BelongsTo
    {
        return $this->belongsTo(ClientMilestone::class, 'client_milestone_id')->withTrashed();
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(ClientPaymentStatus::class, 'payment_status_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    public function paymentGateway(): BelongsTo
    {
        return $this->belongsTo(PaymentGateway::class, 'payment_gateway_id')->withTrashed();
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(ClientPaymentTransaction::class, 'client_payment_term_id')
            ->latest('created_at');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(ClientPaymentSubmission::class, 'client_payment_term_id')
            ->latest('created_at');
    }

    public function scopeForInternalUser(Builder $query, ?User $user): Builder
    {
        if (
            ! $user
            || ! $user->is_active
            || $user->trashed()
            || ! $user->can('dashboard.access')
            || ! $user->can('client_payments.view')
        ) {
            return $query->whereRaw('1 = 0');
        }

        if (! $user->can('client_payments.view_all')) {
            $query->whereHas('project.assignees', fn (Builder $a) => $a->whereKey($user->id));
        }

        return $query;
    }

    public function scopeVisibleToBuyer(Builder $query, ?User $buyer): Builder
    {
        if (
            ! $buyer
            || ! $buyer->is_active
            || $buyer->trashed()
            || ! $buyer->can('client_portal.access')
            || $buyer->can('dashboard.access')
        ) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->whereNull('client_payment_terms.deleted_at')
            ->whereHas('project', fn (Builder $p) => $p->visibleToBuyer($buyer));
    }

    public function statusCode(): string
    {
        if ($this->relationLoaded('status') && $this->status) {
            return (string) $this->status->code;
        }

        return (string) (ClientPaymentStatus::query()->whereKey($this->payment_status_id)->value('code') ?? '');
    }

    public function isPaid(): bool
    {
        return $this->statusCode() === 'paid';
    }

    public function isPendingVerification(): bool
    {
        return $this->statusCode() === 'pending_verification';
    }

    public function isRefunded(): bool
    {
        return $this->statusCode() === 'refunded';
    }

    public function isCancelled(): bool
    {
        return $this->statusCode() === 'cancelled';
    }

    public function isPayable(): bool
    {
        return in_array($this->statusCode(), ['unpaid', 'rejected', 'overdue'], true);
    }

    public function isSandboxPaid(): bool
    {
        return $this->isPaid() && $this->paid_mode === self::PAID_MODE_SANDBOX;
    }

    public function isProductionRevenue(): bool
    {
        return $this->isPaid() && in_array($this->paid_mode, [self::PAID_MODE_PRODUCTION, self::PAID_MODE_MANUAL], true);
    }

    public function latestSubmission(): ?ClientPaymentSubmission
    {
        if ($this->relationLoaded('submissions')) {
            return $this->submissions->first();
        }

        return $this->submissions()->first();
    }

    public function latestTransaction(): ?ClientPaymentTransaction
    {
        if ($this->relationLoaded('transactions')) {
            return $this->transactions->first();
        }

        return $this->transactions()->first();
    }

    public function getPayableKey(): string
    {
        return (string) $this->getKey();
    }

    public function getPayableReference(): string
    {
        return (string) $this->invoice_number;
    }

    public function getPayableTitle(): string
    {
        return (string) $this->title;
    }

    public function getPayableAmount(): int
    {
        return (int) $this->amount;
    }

    public function getPayableCurrency(): string
    {
        return (string) ($this->currency ?: 'IDR');
    }

    public function getPayableCustomerName(): string
    {
        return (string) ($this->project?->buyerProfile?->user?->name ?: 'Client');
    }

    public function getPayableCustomerEmail(): ?string
    {
        return $this->project?->buyerProfile?->user?->email;
    }

    public function getPayableCustomerPhone(): ?string
    {
        return $this->project?->buyerProfile?->phone ?: $this->project?->buyerProfile?->user?->phone;
    }
}
