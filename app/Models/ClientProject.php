<?php

namespace App\Models;

use App\Services\ClientProjectWorkflow;
use App\Services\SiteSettings;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class ClientProject extends BusinessModel
{
    public const TAX_MODE_EXCLUDE = Money::TAX_MODE_EXCLUDE;

    public const TAX_MODE_INCLUDE = Money::TAX_MODE_INCLUDE;

    public const FINANCIAL_FIELDS = [
        'currency',
        'initial_amount',
        'discount_amount',
        'tax_percent',
        'tax_mode',
        'active_total_amount',
    ];

    /** Columns safe to expose in the Buyer Portal (excludes internal_notes). */
    public const BUYER_SAFE_COLUMNS = [
        'client_projects.id',
        'client_projects.code',
        'client_projects.buyer_profile_id',
        'client_projects.portfolio_project_id',
        'client_projects.title',
        'client_projects.summary',
        'client_projects.scope_markdown',
        'client_projects.currency',
        'client_projects.initial_amount',
        'client_projects.discount_amount',
        'client_projects.tax_percent',
        'client_projects.tax_mode',
        'client_projects.active_total_amount',
        'client_projects.client_project_status_id',
        'client_projects.estimated_start_date',
        'client_projects.estimated_end_date',
        'client_projects.revision_limit',
        'client_projects.revision_count',
        'client_projects.estimation_sent_at',
        'client_projects.estimation_approved_at',
        'client_projects.estimation_approved_by',
        'client_projects.estimation_adjustment_note',
        'client_projects.status_reason',
        'client_projects.completed_at',
        'client_projects.created_at',
        'client_projects.updated_at',
    ];

    /** Set temporarily while restoring from Trash so persistence allows resetting to Draft. */
    public bool $resettingForRestore = false;

    /** Explicit actor passed by ClientProjectWorkflow transitions so persistence validates the actor. */
    public ?User $transitionActor = null;

    /** Set temporarily during system financial recalculation (e.g. buyer addendum approval). */
    public bool $allowFinancialSystemUpdate = false;

    protected function casts(): array
    {
        return [
            'initial_amount' => 'integer',
            'discount_amount' => 'integer',
            'tax_percent' => 'decimal:2',
            'active_total_amount' => 'integer',
            'estimated_start_date' => 'date',
            'estimated_end_date' => 'date',
            'revision_limit' => 'integer',
            'revision_count' => 'integer',
            'estimation_sent_at' => 'datetime',
            'estimation_approved_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $project): void {
            if (! $project->exists) {
                if (blank($project->code)) {
                    $project->code = app(ClientProjectWorkflow::class)->generateCode();
                }
                if (blank($project->currency)) {
                    $project->currency = Money::normalizeCurrency(
                        (string) app(SiteSettings::class)->get('client_default_currency', 'IDR')
                    );
                } else {
                    $project->currency = Money::normalizeCurrency($project->currency);
                }
                if (blank($project->client_project_status_id)) {
                    $project->client_project_status_id = ClientProjectStatus::query()
                        ->where('code', 'draft')
                        ->firstOrFail()
                        ->id;
                }
                $project->initial_amount = (int) ($project->initial_amount ?? 0);
                $project->discount_amount = (int) ($project->discount_amount ?? 0);
                if ($project->tax_percent === null) {
                    $project->tax_percent = (float) app(SiteSettings::class)->get('client_default_tax_percent', 0);
                }
                if (blank($project->tax_mode)) {
                    $project->tax_mode = Money::normalizeTaxMode(
                        (string) app(SiteSettings::class)->get('client_default_tax_mode', Money::TAX_MODE_EXCLUDE)
                    );
                }
                if ($project->active_total_amount === null || $project->active_total_amount === 0) {
                    $project->active_total_amount = max(0, $project->initial_amount);
                }
            }

            ClientProjectWorkflow::validatePersistence($project);
        });

        static::deleted(function (self $project): void {
            if (! $project->isForceDeleting()) {
                app(ClientProjectWorkflow::class)->revokePendingProjectInvitations($project);
            }
        });

        static::deleting(function (self $project): void {
            if ($project->isForceDeleting()) {
                if ($project->paymentTerms()->withTrashed()->whereNotNull('paid_at')->exists()) {
                    throw ValidationException::withMessages([
                        'project' => __('client.payment_term_paid_delete_blocked'),
                    ]);
                }
                foreach ($project->paymentTerms()->withTrashed()->get() as $term) {
                    $term->forceDelete();
                }
                foreach ($project->reviews()->withTrashed()->get() as $review) {
                    $review->forceDelete();
                }
                foreach ($project->attachments()->withTrashed()->get() as $attachment) {
                    $attachment->forceDelete();
                }
                foreach ($project->revisions()->withTrashed()->get() as $revision) {
                    $revision->forceDelete();
                }
                foreach ($project->progressComments()->withTrashed()->get() as $comment) {
                    $comment->forceDelete();
                }
                foreach ($project->progressUpdates()->withTrashed()->get() as $update) {
                    $update->forceDelete();
                }
                foreach ($project->checklistItems()->withTrashed()->get() as $checklistItem) {
                    $checklistItem->forceDelete();
                }
                foreach ($project->milestones()->withTrashed()->get() as $milestone) {
                    $milestone->forceDelete();
                }
                foreach ($project->items()->withTrashed()->get() as $item) {
                    $item->forceDelete();
                }
                foreach ($project->addendums()->withTrashed()->get() as $addendum) {
                    $addendum->forceDeletingParent = true;
                    $addendum->forceDelete();
                }
                foreach ($project->estimationNotes()->withTrashed()->get() as $estimationNote) {
                    $estimationNote->forceDelete();
                }
                foreach ($project->buyerAccesses()->withTrashed()->get() as $access) {
                    $access->forceDelete();
                }
                $project->assignees()->detach();
            }
        });

        static::restoring(function (self $project): void {
            $project->resettingForRestore = true;
            $project->client_project_status_id = ClientProjectStatus::query()
                ->where('code', 'draft')
                ->firstOrFail()
                ->id;
        });

        static::restored(function (self $project): void {
            $project->resettingForRestore = false;
        });
    }

    public function buyerProfile(): BelongsTo
    {
        return $this->belongsTo(BuyerProfile::class)->withTrashed();
    }

    public function portfolioProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'portfolio_project_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(ClientProjectStatus::class, 'client_project_status_id');
    }

    public function assignees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'client_project_assignees', 'client_project_id', 'user_id')
            ->withPivot(['is_primary', 'project_role_label'])
            ->withTimestamps();
    }

    public function buyerAccesses(): HasMany
    {
        return $this->hasMany(ClientProjectBuyer::class, 'client_project_id');
    }

    public function buyers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'client_project_buyers', 'client_project_id', 'user_id')
            ->withPivot(['is_primary_buyer', 'invitation_id', 'invited_by', 'accepted_at', 'revoked_at', 'revoked_by'])
            ->wherePivotNull('deleted_at')
            ->withTimestamps();
    }

    public function items(): HasMany
    {
        return $this->hasMany(ClientProjectItem::class, 'client_project_id')
            ->orderBy('sort_order')
            ->orderBy('created_at');
    }

    public function addendums(): HasMany
    {
        return $this->hasMany(ClientProjectAddendum::class, 'client_project_id')
            ->orderBy('created_at');
    }

    public function estimationNotes(): HasMany
    {
        return $this->hasMany(ClientProjectEstimationNote::class, 'client_project_id')
            ->orderBy('created_at');
    }

    public function invitations(): HasMany
    {
        return $this->hasMany(ClientInvitation::class, 'client_project_id')
            ->latest('created_at');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ClientMilestone::class, 'client_project_id')
            ->orderBy('sort_order')
            ->orderBy('created_at');
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(ClientChecklistItem::class, 'client_project_id')
            ->orderBy('sort_order')
            ->orderBy('created_at');
    }

    public function progressUpdates(): HasMany
    {
        return $this->hasMany(ClientProgressUpdate::class, 'client_project_id')
            ->latest('published_at')
            ->latest('created_at');
    }

    public function progressComments(): HasMany
    {
        return $this->hasMany(ClientProgressComment::class, 'client_project_id')
            ->orderBy('created_at');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(ClientProjectRevision::class, 'client_project_id')
            ->orderByDesc('round_number');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(ClientAttachment::class, 'client_project_id')
            ->latest('created_at');
    }

    public function paymentTerms(): HasMany
    {
        return $this->hasMany(ClientPaymentTerm::class, 'client_project_id')
            ->orderBy('sort_order')
            ->orderBy('created_at');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ClientProjectReview::class, 'client_project_id')
            ->latest('created_at');
    }

    /**
     * Computes financial billing totals for the project (separates Production/Manual paid from Sandbox tests).
     *
     * @return array{
     *   active_total: int,
     *   billed_total: int,
     *   paid_total: int,
     *   production_paid_total: int,
     *   sandbox_paid_total: int,
     *   pending_verification_total: int,
     *   remaining_total: int,
     *   unbilled_total: int
     * }
     */
    public function paymentSummary(): array
    {
        $terms = $this->relationLoaded('paymentTerms')
            ? $this->paymentTerms
            : $this->paymentTerms()->with('status')->get();

        $activeTotal = max(0, (int) $this->active_total_amount);
        $billedTotal = 0;
        $paidTotal = 0;
        $productionPaidTotal = 0;
        $sandboxPaidTotal = 0;
        $pendingVerificationTotal = 0;

        foreach ($terms as $term) {
            if ($term->trashed()) {
                continue;
            }
            $code = $term->statusCode();
            $amount = max(0, (int) $term->amount);

            if (! in_array($code, ['cancelled', 'refunded'], true)) {
                $billedTotal += $amount;
            }
            if ($code === 'paid') {
                $paidTotal += $amount;
                if ($term->paid_mode === ClientPaymentTerm::PAID_MODE_SANDBOX) {
                    $sandboxPaidTotal += $amount;
                } else {
                    $productionPaidTotal += $amount;
                }
            } elseif ($code === 'pending_verification') {
                $pendingVerificationTotal += $amount;
            }
        }

        return [
            'active_total' => $activeTotal,
            'billed_total' => $billedTotal,
            'paid_total' => $paidTotal,
            'production_paid_total' => $productionPaidTotal,
            'sandbox_paid_total' => $sandboxPaidTotal,
            'pending_verification_total' => $pendingVerificationTotal,
            'remaining_total' => max(0, $activeTotal - $productionPaidTotal),
            'unbilled_total' => max(0, $activeTotal - $billedTotal),
        ];
    }

    public function estimationApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'estimation_approved_by')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function scopeForInternalUser(Builder $query, ?User $user): Builder
    {
        if (! $user || ! $user->is_active || $user->trashed() || ! $user->can('dashboard.access') || ! $user->can('client_projects.view')) {
            return $query->whereRaw('1 = 0');
        }

        if (! $user->can('client_projects.view_all')) {
            $query->whereHas('assignees', fn (Builder $a) => $a->whereKey($user->id));
        }

        return $query;
    }

    public function scopeVisibleToBuyer(Builder $query, ?User $buyer): Builder
    {
        if (! $buyer || ! $buyer->is_active || $buyer->trashed() || ! $buyer->can('client_portal.access') || $buyer->can('dashboard.access')) {
            return $query->whereRaw('1 = 0');
        }

        return $query
            ->whereNull('client_projects.deleted_at')
            ->whereHas('status', fn (Builder $s) => $s->where('is_visible_to_buyer', true))
            ->whereHas('buyerAccesses', fn (Builder $b) => $b
                ->where('user_id', $buyer->id)
                ->whereNotNull('accepted_at')
                ->whereNull('revoked_at'));
    }

    public function primaryAssignee(): ?User
    {
        $assignees = $this->relationLoaded('assignees') ? $this->assignees : $this->assignees()->get();

        return $assignees->first(fn (User $member): bool => (bool) ($member->pivot?->is_primary ?? false));
    }

    public function isAssignedTo(User $user): bool
    {
        if ($this->relationLoaded('assignees')) {
            return $this->assignees->contains('id', $user->id);
        }

        return $this->assignees()->whereKey($user->id)->exists();
    }

    public function hasPendingEstimationForBuyer(): bool
    {
        $this->loadMissing('status');

        return $this->status?->code === 'estimation' && $this->estimation_approved_at === null;
    }

    public function approvedAddendumsTotal(): int
    {
        if ($this->relationLoaded('addendums')) {
            return (int) $this->addendums
                ->where('status', ClientProjectAddendum::STATUS_APPROVED)
                ->sum('amount_delta');
        }

        return (int) $this->addendums()
            ->where('status', ClientProjectAddendum::STATUS_APPROVED)
            ->sum('amount_delta');
    }

    public function itemsSubtotal(): int
    {
        if ($this->relationLoaded('items')) {
            return (int) $this->items->sum('subtotal');
        }

        return (int) $this->items()->sum('subtotal');
    }
}
