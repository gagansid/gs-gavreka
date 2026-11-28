<?php

namespace App\Services;

use App\Models\ClientInvitation;
use App\Models\ClientInvitationStatus;
use App\Models\ClientProject;
use App\Models\ClientProjectAddendum;
use App\Models\ClientProjectBuyer;
use App\Models\ClientProjectEstimationNote;
use App\Models\ClientProjectStatus;
use App\Models\ClientProjectStatusTransition;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Persistence-enforced state machine, monetary recalculation, team assignment,
 * and buyer estimation/addendum approval workflows for client projects.
 */
class ClientProjectWorkflow
{
    public const REASON_REQUIRED_TARGETS = ['on_hold', 'cancelled'];

    public function __construct(private SiteSettings $settings) {}

    public function generateCode(?int $year = null): string
    {
        $rawPrefix = strtoupper(trim((string) $this->settings->get('client_project_code_prefix', 'GVR')));
        $prefix = preg_replace('/[^A-Z0-9\/_-]+/', '', $rawPrefix) ?: 'GVR';
        $prefix = substr($prefix, 0, 16);
        $year ??= (int) now('UTC')->format('Y');

        return DB::transaction(function () use ($prefix, $year): string {
            $pattern = $prefix.'-'.$year.'-';
            $existing = ClientProject::withTrashed()
                ->where('code', 'like', $pattern.'%')
                ->lockForUpdate()
                ->pluck('code');

            $maxSeq = 0;
            foreach ($existing as $code) {
                $suffix = substr((string) $code, strlen($pattern));
                if (ctype_digit($suffix)) {
                    $maxSeq = max($maxSeq, (int) $suffix);
                }
            }

            $next = $maxSeq + 1;
            do {
                $candidate = sprintf('%s-%04d-%04d', $prefix, $year, $next);
                $next++;
            } while (ClientProject::withTrashed()->where('code', $candidate)->exists());

            return $candidate;
        });
    }

    /**
     * Enforces status transition rules, financial permissions, and numeric invariants at the persistence layer.
     */
    public static function validatePersistence(ClientProject $project): void
    {
        $fail = static fn (string $key, string $message) => throw ValidationException::withMessages([$key => $message]);

        $project->currency = Money::normalizeCurrency($project->currency);
        $project->initial_amount = (int) ($project->initial_amount ?? 0);
        $project->discount_amount = (int) ($project->discount_amount ?? 0);
        $project->active_total_amount = (int) ($project->active_total_amount ?? 0);

        if ($project->initial_amount < 0 || $project->discount_amount < 0 || $project->active_total_amount < 0) {
            $fail('initial_amount', __('client.amount_non_negative'));
        }
        $taxPercent = (float) ($project->tax_percent ?? 0);
        if ($taxPercent < 0 || $taxPercent > 100) {
            $fail('tax_percent', __('client.tax_percent_range'));
        }
        $rawTaxMode = $project->tax_mode;
        if ($rawTaxMode === null || trim((string) $rawTaxMode) === '') {
            $project->tax_mode = Money::TAX_MODE_EXCLUDE;
        } else {
            $cleanTaxMode = strtolower(trim((string) $rawTaxMode));
            if (! in_array($cleanTaxMode, Money::TAX_MODES, true)) {
                $fail('tax_mode', __('client.tax_mode_invalid'));
            }
            $project->tax_mode = $cleanTaxMode;
        }
        if ($project->estimated_start_date && $project->estimated_end_date && $project->estimated_end_date->lt($project->estimated_start_date)) {
            $fail('estimated_end_date', __('client.end_date_after_start'));
        }

        // Prevent internal users without view_financials from mutating monetary fields directly.
        $actor = $project->transitionActor ?? Auth::user();
        if (
            $project->exists
            && ! $project->allowFinancialSystemUpdate
            && $actor instanceof User
            && $actor->can('dashboard.access')
            && $project->isDirty(ClientProject::FINANCIAL_FIELDS)
            && ! Gate::forUser($actor)->allows('manageFinancials', $project)
        ) {
            abort(403);
        }

        $target = ClientProjectStatus::query()->find($project->client_project_status_id);
        if (! $target) {
            $fail('client_project_status_id', __('workflow.missing_status'));
        }

        $statusChanged = ! $project->exists || $project->isDirty('client_project_status_id');
        if ($statusChanged && ! $target->is_active) {
            $fail('client_project_status_id', __('workflow.inactive_status'));
        }

        if ($statusChanged && in_array($target->code, self::REASON_REQUIRED_TARGETS, true) && blank($project->status_reason)) {
            $fail('status_reason', __('client.status_reason_required'));
        }

        if ($project->exists && $project->isDirty('client_project_status_id')) {
            $restoringToDraft = $project->resettingForRestore && $target->code === 'draft';
            if (! $restoringToDraft) {
                $fromId = (string) $project->getRawOriginal('client_project_status_id');
                $transition = ClientProjectStatusTransition::query()
                    ->where('from_status_id', $fromId)
                    ->where('to_status_id', $target->id)
                    ->first();

                if (! $transition) {
                    $fail('client_project_status_id', __('workflow.invalid_transition'));
                }

                if ($actor instanceof User) {
                    self::authorizeTransitionActor($project, $transition, $actor);
                }
            }
        }

        if ($statusChanged && $target->code === 'estimation' && $project->estimation_sent_at === null) {
            $project->estimation_sent_at = now('UTC');
        }
        if ($statusChanged && $target->code === 'completed' && $project->completed_at === null) {
            $project->completed_at = now('UTC');
        }
    }

    public function recalculateAmounts(ClientProject $project, ?int $manualSubtotal = null): ClientProject
    {
        return DB::transaction(function () use ($project, $manualSubtotal): ClientProject {
            $locked = ClientProject::query()
                ->whereKey($project->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $items = $locked->items()->get();

            if ($items->isNotEmpty()) {
                $subtotalItems = 0;
                foreach ($items as $item) {
                    $expected = Money::calculateSubtotal($item->quantity, (int) $item->unit_price);
                    if ((int) $item->subtotal !== $expected) {
                        $item->forceFill(['subtotal' => $expected])->saveQuietly();
                    }
                    $subtotalItems += $expected;
                }
                $afterDiscount = max(0, $subtotalItems - max(0, (int) $locked->discount_amount));
                $tax = Money::calculateTax($afterDiscount, $locked->tax_percent, $locked->tax_mode);
                $initialAmount = $tax['total'];
            } elseif ($manualSubtotal !== null) {
                $afterDiscount = max(0, max(0, $manualSubtotal) - max(0, (int) $locked->discount_amount));
                $tax = Money::calculateTax($afterDiscount, $locked->tax_percent, $locked->tax_mode);
                $initialAmount = $tax['total'];
            } else {
                $initialAmount = max(0, (int) $locked->initial_amount);
            }

            $approvedAddendums = (int) $locked->addendums()
                ->where('status', ClientProjectAddendum::STATUS_APPROVED)
                ->sum('amount_delta');

            $activeTotal = max(0, $initialAmount + $approvedAddendums);

            if ((int) $locked->initial_amount !== $initialAmount || (int) $locked->active_total_amount !== $activeTotal) {
                $locked->allowFinancialSystemUpdate = true;
                $locked->forceFill([
                    'initial_amount' => $initialAmount,
                    'active_total_amount' => $activeTotal,
                ])->save();
                $locked->allowFinancialSystemUpdate = false;
            }

            return $locked->fresh();
        });
    }

    public function transition(
        ClientProject $project,
        string $targetCode,
        User $actor,
        ?string $reason = null,
        bool $confirmWithoutDp = false,
    ): ClientProject {
        [$updated, $fromCode] = DB::transaction(function () use ($project, $targetCode, $actor, $reason, $confirmWithoutDp): array {
            $locked = ClientProject::query()
                ->whereKey($project->getKey())
                ->lockForUpdate()
                ->with('status')
                ->firstOrFail();

            $fromCode = $locked->status?->code;

            $target = ClientProjectStatus::query()->where('code', $targetCode)->first();
            if (! $target) {
                throw ValidationException::withMessages(['target_status' => __('workflow.missing_status')]);
            }
            if (! $target->is_active) {
                throw ValidationException::withMessages(['target_status' => __('workflow.inactive_status')]);
            }
            if ($locked->client_project_status_id === $target->id) {
                throw ValidationException::withMessages(['target_status' => __('workflow.invalid_transition')]);
            }

            $transition = ClientProjectStatusTransition::query()
                ->where('from_status_id', $locked->client_project_status_id)
                ->where('to_status_id', $target->id)
                ->first();

            if (! $transition) {
                throw ValidationException::withMessages(['target_status' => __('workflow.invalid_transition')]);
            }

            self::authorizeTransitionActor($locked, $transition, $actor);

            $cleanReason = filled($reason) ? trim((string) $reason) : null;
            if (in_array($target->code, self::REASON_REQUIRED_TARGETS, true) && $cleanReason === null) {
                throw ValidationException::withMessages(['status_reason' => __('client.status_reason_required')]);
            }

            $isBuyerActor = Gate::forUser($actor)->allows('accessAsBuyer', $locked);
            $overrideNotes = [];

            // K9 gate when moving from estimation to in_progress.
            if ($target->code === 'in_progress' && $locked->status?->code === 'estimation') {
                if (! $isBuyerActor && $locked->estimation_approved_at === null) {
                    if ($cleanReason === null) {
                        throw ValidationException::withMessages(['status_reason' => __('client.start_without_approval_note_required')]);
                    }
                    $overrideNotes[] = 'started_without_buyer_estimation_approval';
                }

                if (! $isBuyerActor && $this->hasUnpaidDepositTerm($locked)) {
                    if (! $confirmWithoutDp) {
                        throw ValidationException::withMessages(['confirm_without_dp' => __('client.dp_unpaid_warning')]);
                    }
                    $overrideNotes[] = 'started_with_unpaid_dp';
                }
            }

            $locked->client_project_status_id = $target->id;
            if ($cleanReason !== null || in_array($target->code, self::REASON_REQUIRED_TARGETS, true)) {
                $locked->status_reason = $cleanReason;
            }
            if ($target->code === 'estimation' && $locked->estimation_sent_at === null) {
                $locked->estimation_sent_at = now('UTC');
            }
            if ($target->code === 'completed') {
                $locked->completed_at = now('UTC');
            }

            $locked->transitionActor = $actor;
            $locked->save();
            $locked->transitionActor = null;

            if ($overrideNotes !== []) {
                activity('gavreka')
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('updated')
                    ->withProperties([
                        'actor_name' => $actor->name,
                        'override_flags' => $overrideNotes,
                        'override_reason' => $cleanReason,
                    ])
                    ->log('ClientProject: workflow override on start');
            }

            if ($target->code === 'cancelled') {
                $this->revokePendingProjectInvitations($locked, $actor);
            }

            return [$locked->fresh(['status', 'buyerProfile.user', 'assignees', 'buyerAccesses.user']), $fromCode];
        });

        $notifier = app(ClientNotifier::class);
        if ($targetCode === 'estimation') {
            $notifier->notifyEstimationSent($updated, $actor);
        } else {
            $notifier->notifyProjectStatusChanged($updated, $actor, $fromCode, $targetCode);
            if ($targetCode === 'completed') {
                $notifier->notifyReviewRequested($updated, $actor);
            }
        }

        return $updated;
    }

    /**
     * Lists active status transitions the given internal actor can perform on this project.
     *
     * @return Collection<int, ClientProjectStatusTransition>
     */
    public function availableTransitions(ClientProject $project, User $actor): Collection
    {
        if (! Gate::forUser($actor)->allows('transition', $project)) {
            return collect();
        }

        return ClientProjectStatusTransition::query()
            ->where('from_status_id', $project->client_project_status_id)
            ->whereIn('allowed_actor', ['internal', 'both'])
            ->with('toStatus')
            ->get()
            ->filter(fn (ClientProjectStatusTransition $t): bool => (bool) $t->toStatus?->is_active && $actor->can($t->permission))
            ->sortBy(fn (ClientProjectStatusTransition $t): int => (int) ($t->toStatus?->sort_order ?? 0))
            ->values();
    }

    public function approveEstimation(ClientProject $project, User $buyer): ClientProject
    {
        $updated = DB::transaction(function () use ($project, $buyer): ClientProject {
            $locked = ClientProject::query()
                ->whereKey($project->getKey())
                ->lockForUpdate()
                ->with(['status', 'assignees'])
                ->firstOrFail();

            abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $locked), 403);

            if ($locked->status?->code !== 'estimation') {
                throw ValidationException::withMessages(['estimation' => __('client.estimation_not_pending')]);
            }
            if ($locked->estimation_approved_at !== null) {
                throw ValidationException::withMessages(['estimation' => __('client.estimation_already_approved')]);
            }

            $inProgress = ClientProjectStatus::query()->where('code', 'in_progress')->where('is_active', true)->first();
            $transition = $inProgress
                ? ClientProjectStatusTransition::query()
                    ->where('from_status_id', $locked->client_project_status_id)
                    ->where('to_status_id', $inProgress->id)
                    ->whereIn('allowed_actor', ['buyer', 'both'])
                    ->first()
                : null;

            $locked->estimation_approved_at = now('UTC');
            $locked->estimation_approved_by = $buyer->id;
            $locked->estimation_adjustment_note = null;
            if ($inProgress && $transition) {
                $locked->client_project_status_id = $inProgress->id;
            }

            $locked->transitionActor = $buyer;
            $locked->save();
            $locked->transitionActor = null;

            return $locked->fresh(['status', 'assignees', 'creator']);
        });

        app(ClientNotifier::class)->notifyEstimationApproved($updated, $buyer);

        return $updated;
    }

    public function requestEstimationAdjustment(ClientProject $project, User $buyer, string $note): ClientProject
    {
        $cleanNote = trim($note);
        Validator::make(['note' => $cleanNote], [
            'note' => ['required', 'string', 'min:3', 'max:2000'],
        ], [], ['note' => __('client.adjustment_note')])->validate();

        $updated = DB::transaction(function () use ($project, $buyer, $cleanNote): ClientProject {
            $locked = ClientProject::query()
                ->whereKey($project->getKey())
                ->lockForUpdate()
                ->with(['status', 'assignees'])
                ->firstOrFail();

            abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $locked), 403);

            if ($locked->status?->code !== 'estimation') {
                throw ValidationException::withMessages(['estimation' => __('client.estimation_not_pending')]);
            }
            if ($locked->estimation_approved_at !== null) {
                throw ValidationException::withMessages(['estimation' => __('client.estimation_already_approved')]);
            }

            $locked->estimation_adjustment_note = $cleanNote;
            $locked->save();

            ClientProjectEstimationNote::create([
                'client_project_id' => $locked->id,
                'author_id' => $buyer->id,
                'kind' => ClientProjectEstimationNote::KIND_BUYER_REQUEST,
                'body' => $cleanNote,
                'amount_snapshot' => (int) $locked->active_total_amount,
                'currency' => $locked->currency,
            ]);

            return $locked->fresh(['status', 'assignees', 'creator']);
        });

        app(ClientNotifier::class)->notifyEstimationAdjustmentRequested($updated, $buyer, $cleanNote);

        return $updated;
    }

    public function replyEstimationAdjustment(ClientProject $project, User $actor, string $reply): ClientProjectEstimationNote
    {
        abort_unless(Gate::forUser($actor)->allows('manageFinancials', $project), 403);

        $cleanReply = trim($reply);
        Validator::make(['reply' => $cleanReply], [
            'reply' => ['required', 'string', 'min:3', 'max:2000'],
        ], [], ['reply' => __('client.estimation_reply_label')])->validate();

        [$updated, $createdNote] = DB::transaction(function () use ($project, $actor, $cleanReply): array {
            $locked = ClientProject::query()
                ->whereKey($project->getKey())
                ->lockForUpdate()
                ->with(['status', 'assignees', 'buyerAccesses.user'])
                ->firstOrFail();

            if ($locked->trashed() || $locked->status?->code !== 'estimation') {
                throw ValidationException::withMessages(['reply' => __('client.estimation_not_pending')]);
            }
            if ($locked->estimation_approved_at !== null) {
                throw ValidationException::withMessages(['reply' => __('client.estimation_already_approved')]);
            }

            $note = ClientProjectEstimationNote::create([
                'client_project_id' => $locked->id,
                'author_id' => $actor->id,
                'kind' => ClientProjectEstimationNote::KIND_ADMIN_REPLY,
                'body' => $cleanReply,
                'amount_snapshot' => (int) $locked->active_total_amount,
                'currency' => $locked->currency,
            ]);

            $locked->estimation_adjustment_note = null;
            $locked->save();

            return [$locked->fresh(['status', 'assignees', 'buyerAccesses.user']), $note->fresh(['author'])];
        });

        app(ClientNotifier::class)->notifyEstimationAdjustmentReplied($updated, $createdNote, $actor);

        return $createdNote;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function proposeAddendum(ClientProject $project, User $actor, array $data): ClientProjectAddendum
    {
        abort_unless(Gate::forUser($actor)->allows('manageFinancials', $project), 403);

        $project->loadMissing('status');
        if ($project->trashed() || in_array($project->status?->code, ['cancelled', 'completed'], true)) {
            throw ValidationException::withMessages(['addendum' => __('client.addendum_project_closed')]);
        }

        $validated = Validator::make($data, [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'amount_delta' => ['required', 'integer'],
            'days_delta' => ['nullable', 'integer', 'min:-365', 'max:3650'],
        ])->validate();

        $amountDelta = (int) $validated['amount_delta'];
        $daysDelta = (int) ($validated['days_delta'] ?? 0);
        $this->validateAddendumDeltas($project, $amountDelta, $daysDelta);

        $addendum = DB::transaction(fn (): ClientProjectAddendum => ClientProjectAddendum::create([
            'client_project_id' => $project->id,
            'title' => trim((string) $validated['title']),
            'description' => trim((string) $validated['description']),
            'amount_delta' => $amountDelta,
            'days_delta' => $daysDelta,
            'status' => ClientProjectAddendum::STATUS_PROPOSED,
        ]));

        app(ClientNotifier::class)->notifyAddendumProposed($project->fresh(['status', 'assignees', 'buyerAccesses.user']), $addendum, $actor);

        return $addendum;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAddendum(ClientProjectAddendum $addendum, User $actor, array $data): ClientProjectAddendum
    {
        $project = $addendum->project()->with('status')->firstOrFail();
        abort_unless(Gate::forUser($actor)->allows('manageFinancials', $project), 403);

        if ($project->trashed() || in_array($project->status?->code, ['cancelled', 'completed'], true)) {
            throw ValidationException::withMessages(['addendum' => __('client.addendum_project_closed')]);
        }

        if ($addendum->status !== ClientProjectAddendum::STATUS_PROPOSED) {
            throw ValidationException::withMessages(['addendum' => __('client.addendum_already_decided')]);
        }

        $validated = Validator::make($data, [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:5000'],
            'amount_delta' => ['required', 'integer'],
            'days_delta' => ['nullable', 'integer', 'min:-365', 'max:3650'],
        ])->validate();

        $amountDelta = (int) $validated['amount_delta'];
        $daysDelta = (int) ($validated['days_delta'] ?? 0);
        $this->validateAddendumDeltas($project, $amountDelta, $daysDelta);

        return DB::transaction(function () use ($addendum, $validated, $amountDelta, $daysDelta): ClientProjectAddendum {
            $locked = ClientProjectAddendum::query()->whereKey($addendum->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== ClientProjectAddendum::STATUS_PROPOSED) {
                throw ValidationException::withMessages(['addendum' => __('client.addendum_already_decided')]);
            }

            $locked->update([
                'title' => trim((string) $validated['title']),
                'description' => trim((string) $validated['description']),
                'amount_delta' => $amountDelta,
                'days_delta' => $daysDelta,
            ]);

            return $locked->fresh();
        });
    }

    private function validateAddendumDeltas(ClientProject $project, int $amountDelta, int $daysDelta): void
    {
        if ($amountDelta === 0 && $daysDelta === 0) {
            throw ValidationException::withMessages([
                'amount_delta' => __('client.addendum_delta_required'),
            ]);
        }

        if (($project->active_total_amount + $amountDelta) < 0) {
            throw ValidationException::withMessages([
                'amount_delta' => __('client.amount_non_negative'),
            ]);
        }

        if (
            $daysDelta < 0
            && $project->estimated_start_date !== null
            && $project->estimated_end_date !== null
            && $project->estimated_end_date->copy()->addDays($daysDelta)->lt($project->estimated_start_date)
        ) {
            throw ValidationException::withMessages([
                'days_delta' => __('client.end_date_after_start'),
            ]);
        }
    }

    public function decideAddendum(
        ClientProjectAddendum $addendum,
        User $buyer,
        bool $approve,
        ?string $note = null,
    ): ClientProjectAddendum {
        $cleanNote = filled($note) ? trim((string) $note) : null;
        if ($cleanNote !== null && mb_strlen($cleanNote) > 2000) {
            throw ValidationException::withMessages(['decision_note' => __('validation.max.string', ['attribute' => __('client.decision_note'), 'max' => 2000])]);
        }

        [$decided, $project] = DB::transaction(function () use ($addendum, $buyer, $approve, $cleanNote): array {
            $lockedAddendum = ClientProjectAddendum::query()
                ->whereKey($addendum->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $lockedProject = ClientProject::query()
                ->whereKey($lockedAddendum->client_project_id)
                ->lockForUpdate()
                ->with(['status', 'assignees'])
                ->firstOrFail();

            abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $lockedProject), 403);

            if ($lockedAddendum->status !== ClientProjectAddendum::STATUS_PROPOSED) {
                throw ValidationException::withMessages(['addendum' => __('client.addendum_already_decided')]);
            }

            $lockedAddendum->decidingByBuyer = true;
            $lockedAddendum->forceFill([
                'status' => $approve ? ClientProjectAddendum::STATUS_APPROVED : ClientProjectAddendum::STATUS_REJECTED,
                'decided_by' => $buyer->id,
                'decided_at' => now('UTC'),
                'decision_note' => $cleanNote,
            ])->save();
            $lockedAddendum->decidingByBuyer = false;

            if ($approve) {
                $this->recalculateAmounts($lockedProject);

                if ((int) $lockedAddendum->days_delta !== 0) {
                    $lockedProject->refresh();
                    if ($lockedProject->estimated_end_date !== null) {
                        $lockedProject->estimated_end_date = $lockedProject->estimated_end_date->copy()->addDays((int) $lockedAddendum->days_delta);
                        $lockedProject->save();
                    } elseif ($lockedProject->estimated_start_date !== null && $lockedAddendum->days_delta > 0) {
                        $lockedProject->estimated_end_date = $lockedProject->estimated_start_date->copy()->addDays((int) $lockedAddendum->days_delta);
                        $lockedProject->save();
                    }
                }
            }

            return [$lockedAddendum->fresh(), $lockedProject->fresh(['assignees', 'creator'])];
        });

        app(ClientNotifier::class)->notifyAddendumDecided($project, $decided, $buyer, $approve);

        return $decided;
    }

    /**
     * Syncs project PIC/Developer team with strict internal-user validation and RelationAudit.
     *
     * @param  array<int, array{user_id: string, is_primary?: bool, project_role_label?: string|null}>  $entries
     */
    public function syncAssignees(ClientProject $project, array $entries, User $actor, bool $skipAuth = false): void
    {
        if (! $skipAuth) {
            abort_unless(Gate::forUser($actor)->allows('assignTeam', $project), 403);
        }

        $changeSummary = DB::transaction(function () use ($project, $entries, $actor): array {
            $before = RelationAudit::snapshot($project);
            $beforeAssignees = $project->assignees()->get();
            $beforeIds = $beforeAssignees->pluck('id')->all();
            $beforePrimaryId = $beforeAssignees->first(fn (User $u): bool => (bool) ($u->pivot?->is_primary ?? false))?->id;

            $requested = collect($entries)
                ->filter(fn (mixed $row): bool => is_array($row) && filled($row['user_id'] ?? null))
                ->unique(fn (array $row): string => (string) $row['user_id'])
                ->values();

            $validUsers = $requested->isEmpty() ? collect() : User::query()
                ->whereIn('id', $requested->pluck('user_id')->all())
                ->where('is_active', true)
                ->get()
                ->filter(fn (User $u): bool => $u->can('dashboard.access') && ! $u->can('client_portal.access'))
                ->keyBy('id');

            $rows = $requested
                ->filter(fn (array $row): bool => $validUsers->has((string) $row['user_id']))
                ->values();

            if ($rows->isEmpty()) {
                $rows = collect([[
                    'user_id' => $actor->id,
                    'is_primary' => true,
                    'project_role_label' => null,
                ]]);
            }

            $primaryAssigned = false;
            $payload = [];
            foreach ($rows as $row) {
                $userId = (string) $row['user_id'];
                $isPrimary = (bool) ($row['is_primary'] ?? false);
                if ($isPrimary && ! $primaryAssigned) {
                    $primaryAssigned = true;
                } else {
                    $isPrimary = false;
                }

                $roleLabel = trim((string) ($row['project_role_label'] ?? ''));
                $payload[$userId] = [
                    'is_primary' => $isPrimary,
                    'project_role_label' => $roleLabel === '' ? null : mb_substr($roleLabel, 0, 60),
                ];
            }

            if (! $primaryAssigned && count($payload) === 1) {
                $onlyKey = array_key_first($payload);
                $payload[$onlyKey]['is_primary'] = true;
            }

            $project->assignees()->sync($payload);
            RelationAudit::record($project, $before);

            $afterIds = array_keys($payload);
            $afterPrimaryId = null;
            foreach ($payload as $uid => $pivotData) {
                if (! empty($pivotData['is_primary'])) {
                    $afterPrimaryId = (string) $uid;
                    break;
                }
            }

            return [
                'added' => array_values(array_diff($afterIds, $beforeIds)),
                'removed' => array_values(array_diff($beforeIds, $afterIds)),
                'before_primary' => $beforePrimaryId,
                'after_primary' => $afterPrimaryId,
            ];
        });

        app(ClientNotifier::class)->notifyProjectTeamChanged(
            $project->fresh(['assignees', 'buyerProfile.user']),
            $actor,
            $changeSummary['added'],
            $changeSummary['removed'],
            $changeSummary['before_primary'],
            $changeSummary['after_primary'],
        );
    }

    public function revokeBuyerAccess(ClientProject $project, ClientProjectBuyer $access, User $actor): void
    {
        abort_unless(
            Gate::forUser($actor)->allows('update', $project) || Gate::forUser($actor)->allows('assignTeam', $project),
            403
        );
        abort_unless($access->client_project_id === $project->id, 404);

        DB::transaction(function () use ($project, $access, $actor): void {
            $before = RelationAudit::snapshot($project);
            $locked = ClientProjectBuyer::query()->whereKey($access->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->revoked_at !== null) {
                return;
            }

            $locked->forceFill([
                'revoked_at' => now('UTC'),
                'revoked_by' => $actor->id,
            ])->save();

            RelationAudit::record($project, $before);
        });
    }

    public function revokePendingProjectInvitations(ClientProject $project, ?User $actor = null): int
    {
        $pendingStatusId = ClientInvitationStatus::query()->where('code', 'pending')->value('id');
        $revokedStatusId = ClientInvitationStatus::query()->where('code', 'revoked')->value('id');
        if (! $pendingStatusId || ! $revokedStatusId) {
            return 0;
        }

        $invitations = ClientInvitation::query()
            ->where('client_project_id', $project->id)
            ->where('invitation_status_id', $pendingStatusId)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->get();

        $revokerId = $actor?->id ?? Auth::id();
        $now = now('UTC');

        foreach ($invitations as $invitation) {
            $invitation->forceFill([
                'invitation_status_id' => $revokedStatusId,
                'revoked_at' => $now,
                'revoked_by' => $revokerId,
            ])->save();
        }

        return $invitations->count();
    }

    private static function authorizeTransitionActor(
        ClientProject $project,
        ClientProjectStatusTransition $transition,
        User $actor,
    ): void {
        $isBuyer = Gate::forUser($actor)->allows('accessAsBuyer', $project);
        $isInternal = Gate::forUser($actor)->allows('transition', $project) && $actor->can($transition->permission);

        $allowed = match ($transition->allowed_actor) {
            'buyer' => $isBuyer,
            'both' => $isBuyer || $isInternal,
            default => $isInternal,
        };

        abort_unless($allowed, 403);
    }

    private function hasUnpaidDepositTerm(ClientProject $project): bool
    {
        if (! Schema::hasTable('client_payment_terms') || ! Schema::hasTable('client_payment_statuses')) {
            return false;
        }

        $paidStatusId = DB::table('client_payment_statuses')->where('code', 'paid')->value('id');
        $cancelledStatusId = DB::table('client_payment_statuses')->where('code', 'cancelled')->value('id');

        $query = DB::table('client_payment_terms')
            ->where('client_project_id', $project->id)
            ->whereNull('deleted_at');

        if ($paidStatusId) {
            $query->where('payment_status_id', '!=', $paidStatusId);
        }
        if ($cancelledStatusId) {
            $query->where('payment_status_id', '!=', $cancelledStatusId);
        }

        return $query->exists();
    }
}
