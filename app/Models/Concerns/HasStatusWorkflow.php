<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reusable database-master status state machine & Maker-Checker approval trait for BusinessModel subclasses.
 *
 * Enforces allowed transitions, server-side permissions (without global Owner bypass),
 * and optional Maker-Checker separation of duties at both the UI action layer and
 * the Eloquent `saving` persistence hook (`AGENTS.md` Rules 4, 6, and 8).
 */
trait HasStatusWorkflow
{
    public ?User $workflowTransitionActor = null;

    public ?string $workflowTransitionNote = null;

    public bool $workflowEnforceNote = false;

    /**
     * Eloquent model class of the database status master table (e.g. LeaveStatus::class).
     *
     * @return class-string<Model>
     */
    abstract public static function workflowStatusModel(): string;

    public static function workflowStatusForeignKey(): string
    {
        return 'status_id';
    }

    /**
     * Optional Eloquent model class storing allowed transitions (`from_status_id`, `to_status_id`, `permission`).
     *
     * @return class-string<Model>|null
     */
    public static function workflowTransitionModel(): ?string
    {
        return null;
    }

    /**
     * Optional code-based transition matrix when not using a dedicated transition table:
     * [
     *   'draft' => ['submitted' => 'orders.submit'],
     *   'submitted' => [
     *     'approved' => ['permission' => 'orders.approve', 'maker_checker' => true],
     *     'rejected' => ['permission' => 'orders.approve', 'requires_note' => true],
     *   ],
     * ]
     *
     * @return array<string, array<string, string|array{permission?: ?string, maker_checker?: bool, requires_note?: bool}>>
     */
    public static function workflowTransitionsMap(): array
    {
        return [];
    }

    public static function workflowInitialStatusCode(): string
    {
        return 'draft';
    }

    /**
     * Target status codes that forbid the creator/submitter from approving their own record.
     *
     * @return list<string>
     */
    public static function workflowMakerCheckerTargets(): array
    {
        return [];
    }

    /**
     * Target status codes that require a non-empty reason/note when transitioning via transitionStatusTo().
     *
     * @return list<string>
     */
    public static function workflowNoteRequiredTargets(): array
    {
        return ['rejected', 'needs_revision'];
    }

    /**
     * Optional column on this model where the latest transition note/reason should also be persisted.
     */
    public static function workflowNoteColumn(): ?string
    {
        return null;
    }

    public function workflowInitiatorId(): ?string
    {
        $submittedBy = $this->getAttribute('submitted_by');
        if (is_string($submittedBy) && $submittedBy !== '') {
            return $submittedBy;
        }

        $createdBy = $this->getAttribute('created_by');

        return is_string($createdBy) && $createdBy !== '' ? $createdBy : null;
    }

    public function workflowStatus(): BelongsTo
    {
        return $this->belongsTo(static::workflowStatusModel(), static::workflowStatusForeignKey());
    }

    protected static function bootHasStatusWorkflow(): void
    {
        static::saving(function (Model $model): void {
            $fk = static::workflowStatusForeignKey();
            if (! $model->exists && ! filled($model->getAttribute($fk))) {
                $statusClass = static::workflowStatusModel();
                $initial = $statusClass::query()
                    ->where('code', static::workflowInitialStatusCode())
                    ->first();

                if ($initial instanceof Model) {
                    $model->setAttribute($fk, $initial->getKey());
                }
            }

            /** @var self $model */
            $model->assertValidWorkflowState();
        });
    }

    public function currentWorkflowStatusCode(): string
    {
        $fk = static::workflowStatusForeignKey();
        if ($this->relationLoaded('workflowStatus') && $this->workflowStatus instanceof Model) {
            return (string) $this->workflowStatus->getAttribute('code');
        }

        $statusClass = static::workflowStatusModel();
        $id = $this->getAttribute($fk);
        if (! filled($id)) {
            return '';
        }

        return (string) ($statusClass::query()->whereKey($id)->value('code') ?? '');
    }

    /**
     * Returns all active target status models reachable and authorized for $actor from the current status.
     *
     * @return Collection<int, Model>
     */
    public function availableWorkflowTargets(?User $actor = null): Collection
    {
        $actor ??= Auth::user() instanceof User ? Auth::user() : null;
        $statusClass = static::workflowStatusModel();
        $fk = static::workflowStatusForeignKey();
        $currentId = $this->getAttribute($fk);

        if (! filled($currentId)) {
            return collect();
        }

        $fromStatus = $statusClass::query()->whereKey($currentId)->first();
        if (! $fromStatus instanceof Model) {
            return collect();
        }

        /** @var EloquentCollection<int, Model> $candidates */
        $candidates = $statusClass::query()->orderBy('sort_order')->get();

        return $candidates
            ->filter(function (Model $target) use ($fromStatus, $actor): bool {
                if ((string) $target->getKey() === (string) $fromStatus->getKey()) {
                    return false;
                }
                if (($target->getAttribute('is_active') ?? true) === false) {
                    return false;
                }

                $rule = $this->resolveWorkflowTransitionRule($fromStatus, $target);
                if ($rule === null) {
                    return false;
                }

                if ($actor instanceof User) {
                    if (! $actor->is_active || $actor->trashed()) {
                        return false;
                    }
                    if ($rule['permission'] !== null && $rule['permission'] !== '' && ! $actor->can($rule['permission'])) {
                        return false;
                    }
                    if ($rule['maker_checker'] && $this->isSelfApproval($actor)) {
                        return false;
                    }
                }

                return true;
            })
            ->values();
    }

    public function statusTargetRequiresNote(string $targetCode): bool
    {
        if (in_array($targetCode, static::workflowNoteRequiredTargets(), true)) {
            return true;
        }

        $fromCode = $this->currentWorkflowStatusCode();
        $map = static::workflowTransitionsMap();
        $entry = $map[$fromCode][$targetCode] ?? null;

        return is_array($entry) && ! empty($entry['requires_note']);
    }

    /**
     * Atomically transitions this record to $targetCode inside a DB transaction with row lock and explicit audit.
     */
    public function transitionStatusTo(string $targetCode, ?User $actor = null, ?string $note = null): static
    {
        $actor ??= Auth::user() instanceof User ? Auth::user() : null;
        $fk = static::workflowStatusForeignKey();
        $statusClass = static::workflowStatusModel();
        $cleanNote = $note !== null && trim($note) !== '' ? trim($note) : null;

        $target = $statusClass::query()->where('code', trim($targetCode))->first();
        if (! $target instanceof Model) {
            throw ValidationException::withMessages([
                $fk => __('workflow.missing_status'),
            ]);
        }

        $updated = DB::transaction(function () use ($target, $actor, $cleanNote, $fk, $statusClass): static {
            /** @var static $locked */
            $locked = static::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            $fromId = (string) $locked->getAttribute($fk);
            $fromStatus = $statusClass::query()->whereKey($fromId)->first();

            $locked->workflowTransitionActor = $actor;
            $locked->workflowTransitionNote = $cleanNote;
            $locked->workflowEnforceNote = true;
            $locked->setAttribute($fk, $target->getKey());

            $noteColumn = static::workflowNoteColumn();
            if ($noteColumn !== null && $cleanNote !== null) {
                $locked->setAttribute($noteColumn, $cleanNote);
            }

            try {
                $locked->save();
            } finally {
                $locked->workflowTransitionActor = null;
                $locked->workflowTransitionNote = null;
                $locked->workflowEnforceNote = false;
            }

            $logger = activity('gavreka')
                ->performedOn($locked)
                ->event('workflow_transitioned')
                ->withProperties([
                    'actor_name' => $actor?->name ?? __('admin.system'),
                    'locale' => app()->getLocale(),
                    'old' => [
                        'from_status_id' => $fromId,
                        'code' => (string) ($fromStatus?->getAttribute('code') ?? ''),
                    ],
                    'attributes' => array_filter([
                        'to_status_id' => (string) $target->getKey(),
                        'code' => (string) $target->getAttribute('code'),
                        'transition_note' => $cleanNote,
                    ], static fn (mixed $v): bool => $v !== null),
                    'changed_fields' => array_values(array_filter([
                        'to_status_id',
                        'code',
                        $cleanNote !== null ? 'transition_note' : null,
                    ])),
                ]);

            if ($actor instanceof User) {
                $logger->causedBy($actor);
            }

            $logger->log('Workflow status transitioned');

            return $locked->fresh(['workflowStatus']) ?? $locked;
        });

        return $updated;
    }

    protected function assertValidWorkflowState(): void
    {
        $fk = static::workflowStatusForeignKey();
        $statusClass = static::workflowStatusModel();
        $targetId = $this->getAttribute($fk);

        if (! filled($targetId)) {
            throw ValidationException::withMessages([
                $fk => __('workflow.missing_status'),
            ]);
        }

        $target = $statusClass::query()->whereKey($targetId)->first();
        if (! $target instanceof Model) {
            throw ValidationException::withMessages([
                $fk => __('workflow.missing_status'),
            ]);
        }

        $isRestoring = $this->exists
            && $this->isDirty('deleted_at')
            && $this->getAttribute('deleted_at') === null
            && $this->getRawOriginal('deleted_at') !== null;

        $changed = ! $this->exists || $this->isDirty($fk);
        if (! $changed || $isRestoring) {
            return;
        }

        if (($target->getAttribute('is_active') ?? true) === false) {
            throw ValidationException::withMessages([
                $fk => __('workflow.inactive_status'),
            ]);
        }

        if (! $this->exists) {
            return;
        }

        $fromId = $this->getRawOriginal($fk);
        if ((string) $fromId === (string) $target->getKey()) {
            return;
        }

        $fromStatus = filled($fromId) ? $statusClass::query()->whereKey($fromId)->first() : null;
        if (! $fromStatus instanceof Model) {
            throw ValidationException::withMessages([
                $fk => __('workflow.missing_status'),
            ]);
        }

        $rule = $this->resolveWorkflowTransitionRule($fromStatus, $target);
        if ($rule === null) {
            throw ValidationException::withMessages([
                $fk => __('workflow.invalid_transition'),
            ]);
        }

        $actor = $this->workflowTransitionActor ?? (Auth::user() instanceof User ? Auth::user() : null);
        if ($actor instanceof User) {
            if (! $actor->is_active || $actor->trashed()) {
                abort(403);
            }
            if ($rule['permission'] !== null && $rule['permission'] !== '' && ! $actor->can($rule['permission'])) {
                abort(403);
            }
            if ($rule['maker_checker'] && $this->isSelfApproval($actor)) {
                throw ValidationException::withMessages([
                    $fk => __('workflow.self_approval_forbidden'),
                ]);
            }
        }

        if ($this->workflowEnforceNote && $rule['requires_note'] && blank($this->workflowTransitionNote)) {
            throw ValidationException::withMessages([
                'note' => __('workflow.transition_note_required'),
            ]);
        }
    }

    /**
     * @return array{permission: ?string, maker_checker: bool, requires_note: bool}|null
     */
    protected function resolveWorkflowTransitionRule(Model $fromStatus, Model $targetStatus): ?array
    {
        $fromCode = (string) $fromStatus->getAttribute('code');
        $toCode = (string) $targetStatus->getAttribute('code');
        $defaultMakerChecker = in_array($toCode, static::workflowMakerCheckerTargets(), true);
        $defaultRequiresNote = in_array($toCode, static::workflowNoteRequiredTargets(), true);

        $transitionModel = static::workflowTransitionModel();
        if ($transitionModel !== null) {
            $row = $transitionModel::query()
                ->where('from_status_id', $fromStatus->getKey())
                ->where('to_status_id', $targetStatus->getKey())
                ->first();

            if (! $row instanceof Model) {
                return null;
            }
            if (($row->getAttribute('is_active') ?? true) === false) {
                return null;
            }

            $permission = $row->getAttribute('permission');

            return [
                'permission' => is_string($permission) && $permission !== '' ? $permission : null,
                'maker_checker' => (bool) ($row->getAttribute('requires_maker_checker') ?? $defaultMakerChecker),
                'requires_note' => (bool) ($row->getAttribute('requires_note') ?? $defaultRequiresNote),
            ];
        }

        $map = static::workflowTransitionsMap();
        if (! isset($map[$fromCode]) || ! array_key_exists($toCode, $map[$fromCode])) {
            return null;
        }

        $spec = $map[$fromCode][$toCode];
        if (is_string($spec)) {
            return [
                'permission' => $spec !== '' ? $spec : null,
                'maker_checker' => $defaultMakerChecker,
                'requires_note' => $defaultRequiresNote,
            ];
        }

        return [
            'permission' => isset($spec['permission']) && is_string($spec['permission']) && $spec['permission'] !== ''
                ? $spec['permission']
                : null,
            'maker_checker' => (bool) ($spec['maker_checker'] ?? $defaultMakerChecker),
            'requires_note' => (bool) ($spec['requires_note'] ?? $defaultRequiresNote),
        ];
    }

    private function isSelfApproval(User $actor): bool
    {
        $initiatorId = $this->workflowInitiatorId();

        return $initiatorId !== null && hash_equals($initiatorId, (string) $actor->getKey());
    }
}
