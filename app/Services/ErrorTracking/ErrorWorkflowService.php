<?php

namespace App\Services\ErrorTracking;

use App\Models\ErrorStatus;
use App\Models\SystemErrorLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Transactional, server-authorized workflow mutations for SystemErrorLog resolution & triage.
 */
class ErrorWorkflowService
{
    public function resolve(SystemErrorLog $log, User $actor, ?string $notes = null, ?string $assigneeId = null, bool $updateAssignee = false): SystemErrorLog
    {
        return $this->transitionStatus($log, $actor, ErrorStatus::CODE_RESOLVED, $notes, $assigneeId, $updateAssignee);
    }

    public function reopen(SystemErrorLog $log, User $actor, ?string $notes = null): SystemErrorLog
    {
        return $this->transitionStatus($log, $actor, ErrorStatus::CODE_OPEN, $notes, null, false);
    }

    public function investigate(SystemErrorLog $log, User $actor, ?string $assigneeId = null, ?string $notes = null, bool $updateAssignee = true): SystemErrorLog
    {
        return $this->transitionStatus($log, $actor, ErrorStatus::CODE_INVESTIGATING, $notes, $assigneeId, $updateAssignee);
    }

    public function ignore(SystemErrorLog $log, User $actor, ?string $notes = null): SystemErrorLog
    {
        return $this->transitionStatus($log, $actor, ErrorStatus::CODE_IGNORED, $notes, null, false);
    }

    public function assign(SystemErrorLog $log, User $actor, ?string $assigneeId, ?string $notes = null): SystemErrorLog
    {
        Gate::forUser($actor)->authorize('update', $log);

        $assigneeId = $this->validateAssignee($assigneeId);

        return DB::transaction(function () use ($log, $assigneeId, $notes): SystemErrorLog {
            /** @var SystemErrorLog $fresh */
            $fresh = SystemErrorLog::withTrashed()->lockForUpdate()->findOrFail($log->id);
            $fresh->assigned_to = $assigneeId;

            if ($notes !== null && trim($notes) !== '') {
                $fresh->resolution_notes = trim($notes);
            }

            $fresh->save();

            return $fresh->load(['severity', 'status', 'assignee', 'resolver']);
        });
    }

    public function transitionStatus(
        SystemErrorLog $log,
        User $actor,
        string $statusCode,
        ?string $notes = null,
        ?string $assigneeId = null,
        bool $updateAssignee = false,
    ): SystemErrorLog {
        $log->loadMissing('status');
        $currentCode = $log->status?->code;

        // Resolving or reopening a resolved error always requires error_logs.resolve on the server.
        if ($statusCode === ErrorStatus::CODE_RESOLVED || $currentCode === ErrorStatus::CODE_RESOLVED) {
            Gate::forUser($actor)->authorize('resolve', $log);
        } else {
            Gate::forUser($actor)->authorize('update', $log);
        }

        $target = ErrorStatus::query()->where('code', $statusCode)->first();
        if (! $target) {
            throw ValidationException::withMessages(['error_status_id' => __('workflow.missing_status')]);
        }
        if (! $target->is_active) {
            throw ValidationException::withMessages(['error_status_id' => __('workflow.inactive_status')]);
        }

        $validatedAssignee = $updateAssignee ? $this->validateAssignee($assigneeId) : null;

        return DB::transaction(function () use ($log, $actor, $target, $notes, $validatedAssignee, $updateAssignee): SystemErrorLog {
            /** @var SystemErrorLog $fresh */
            $fresh = SystemErrorLog::withTrashed()->lockForUpdate()->findOrFail($log->id);
            $fresh->error_status_id = $target->id;

            if ($target->code === ErrorStatus::CODE_RESOLVED) {
                $fresh->resolved_by = $actor->id;
                $fresh->resolved_at = now('UTC');
                $fresh->is_regressed = false;
            } elseif ($target->code === ErrorStatus::CODE_OPEN || $target->code === ErrorStatus::CODE_INVESTIGATING) {
                $fresh->resolved_by = null;
                $fresh->resolved_at = null;
            }

            if ($updateAssignee) {
                $fresh->assigned_to = $validatedAssignee;
            }

            if ($notes !== null && trim($notes) !== '') {
                $fresh->resolution_notes = trim($notes);
            }

            $fresh->save();

            return $fresh->load(['severity', 'status', 'assignee', 'resolver']);
        });
    }

    private function validateAssignee(?string $assigneeId): ?string
    {
        if ($assigneeId === null || trim($assigneeId) === '') {
            return null;
        }

        $assignee = User::query()
            ->whereKey($assigneeId)
            ->where('is_active', true)
            ->first();

        if (! $assignee || ! $assignee->can('dashboard.access')) {
            throw ValidationException::withMessages(['assigned_to' => __('error_logs.invalid_assignee')]);
        }

        return $assigneeId;
    }
}
