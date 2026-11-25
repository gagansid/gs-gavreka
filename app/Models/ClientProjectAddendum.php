<?php

namespace App\Models;

use App\Services\ClientProjectWorkflow;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ClientProjectAddendum extends BusinessModel
{
    public const STATUS_PROPOSED = 'proposed';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_PROPOSED,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
    ];

    /** Set temporarily by ClientProjectWorkflow::decideAddendum when the buyer makes a decision. */
    public bool $decidingByBuyer = false;

    /** Set temporarily when a trashed parent ClientProject is being permanently deleted. */
    public bool $forceDeletingParent = false;

    protected function casts(): array
    {
        return [
            'amount_delta' => 'integer',
            'days_delta' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $addendum): void {
            $project = $addendum->project()->withTrashed()->first();
            if (! $project) {
                throw ValidationException::withMessages(['client_project_id' => __('client.project_not_found')]);
            }

            if ($user = Auth::user()) {
                abort_unless(Gate::forUser($user)->allows('manageFinancials', $project), 403);
            }

            $addendum->status = $addendum->status ?: self::STATUS_PROPOSED;
            if (! in_array($addendum->status, self::STATUSES, true)) {
                throw ValidationException::withMessages(['status' => __('workflow.invalid_transition')]);
            }
            $addendum->amount_delta = (int) ($addendum->amount_delta ?? 0);
            $addendum->days_delta = (int) ($addendum->days_delta ?? 0);
        });

        static::updating(function (self $addendum): void {
            $originalStatus = (string) $addendum->getRawOriginal('status');

            if ($originalStatus === self::STATUS_APPROVED) {
                throw ValidationException::withMessages(['status' => __('client.addendum_approved_locked')]);
            }

            if (! in_array((string) $addendum->status, self::STATUSES, true)) {
                throw ValidationException::withMessages(['status' => __('workflow.invalid_transition')]);
            }

            $project = $addendum->project()->withTrashed()->first();
            if (! $project) {
                throw ValidationException::withMessages(['client_project_id' => __('client.project_not_found')]);
            }

            if ($addendum->decidingByBuyer) {
                return;
            }

            if ($user = Auth::user()) {
                abort_unless(Gate::forUser($user)->allows('manageFinancials', $project), 403);
            }

            if ($addendum->isDirty('status') && $addendum->status !== self::STATUS_PROPOSED) {
                throw ValidationException::withMessages(['status' => __('client.addendum_buyer_decision_only')]);
            }
        });

        static::deleting(function (self $addendum): void {
            if ($addendum->forceDeletingParent) {
                return;
            }

            if ((string) $addendum->getRawOriginal('status') === self::STATUS_APPROVED) {
                throw ValidationException::withMessages(['addendum' => __('client.addendum_approved_locked')]);
            }

            $project = $addendum->project()->withTrashed()->first();
            if ($project && ($user = Auth::user())) {
                abort_unless(Gate::forUser($user)->allows('manageFinancials', $project), 403);
            }
        });

        static::deleted(function (self $addendum): void {
            if ($addendum->forceDeletingParent) {
                return;
            }
            $project = $addendum->project()->first();
            if ($project && ! $project->trashed()) {
                app(ClientProjectWorkflow::class)->recalculateAmounts($project);
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by')->withTrashed();
    }

    public function isProposed(): bool
    {
        return $this->status === self::STATUS_PROPOSED;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }
}
