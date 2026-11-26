<?php

namespace App\Services;

use App\Models\ClientChecklistItem;
use App\Models\ClientMilestone;
use App\Models\ClientMilestoneStatus;
use App\Models\ClientProgressComment;
use App\Models\ClientProgressUpdate;
use App\Models\ClientProject;
use App\Models\ClientProjectRevision;
use App\Models\ClientProjectStatus;
use App\Models\ClientProjectStatusTransition;
use App\Models\User;
use App\Support\Locales;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Coordinates 3-layer project progress (milestones, checklist items + buyer verification,
 * progress updates), buyer/team discussion vs private internal notes, and revision rounds.
 */
class ClientProgressService
{
    public function __construct(private ClientAttachmentService $attachments) {}

    /** @param  array<string, mixed>  $data */
    public function createMilestone(ClientProject $project, User $actor, array $data): ClientMilestone
    {
        abort_unless(! $project->trashed() && Gate::forUser($actor)->allows('createProgress', $project), 403);

        $validated = $this->validateMilestoneData($project, $data);

        return DB::transaction(function () use ($project, $validated): ClientMilestone {
            $sortOrder = isset($validated['sort_order'])
                ? (int) $validated['sort_order']
                : ((int) $project->milestones()->max('sort_order') + 1);

            $statusId = ($validated['milestone_status_id'] ?? null)
                ?: ClientMilestoneStatus::query()->where('code', 'pending')->firstOrFail()->id;

            return ClientMilestone::create([
                'client_project_id' => $project->id,
                'title' => trim((string) $validated['title']),
                'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
                'sort_order' => max(0, $sortOrder),
                'weight_percent' => isset($validated['weight_percent']) && $validated['weight_percent'] !== ''
                    ? (int) $validated['weight_percent']
                    : null,
                'due_date' => filled($validated['due_date'] ?? null) ? $validated['due_date'] : null,
                'assignee_id' => filled($validated['assignee_id'] ?? null) ? $validated['assignee_id'] : null,
                'milestone_status_id' => $statusId,
            ]);
        });
    }

    /** @param  array<string, mixed>  $data */
    public function updateMilestone(ClientMilestone $milestone, User $actor, array $data): ClientMilestone
    {
        $project = $milestone->project()->withTrashed()->firstOrFail();
        abort_unless(! $project->trashed() && Gate::forUser($actor)->allows('updateProgress', $project), 403);

        $validated = $this->validateMilestoneData($project, $data);

        return DB::transaction(function () use ($milestone, $validated): ClientMilestone {
            $milestone->update([
                'title' => trim((string) $validated['title']),
                'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
                'sort_order' => isset($validated['sort_order']) ? max(0, (int) $validated['sort_order']) : $milestone->sort_order,
                'weight_percent' => isset($validated['weight_percent']) && $validated['weight_percent'] !== ''
                    ? (int) $validated['weight_percent']
                    : null,
                'due_date' => array_key_exists('due_date', $validated)
                    ? (filled($validated['due_date']) ? $validated['due_date'] : null)
                    : $milestone->due_date,
                'assignee_id' => array_key_exists('assignee_id', $validated)
                    ? (filled($validated['assignee_id']) ? $validated['assignee_id'] : null)
                    : $milestone->assignee_id,
                'milestone_status_id' => filled($validated['milestone_status_id'] ?? null)
                    ? $validated['milestone_status_id']
                    : $milestone->milestone_status_id,
            ]);

            return $milestone->fresh(['status', 'assignee']);
        });
    }

    public function deleteMilestone(ClientMilestone $milestone, User $actor): void
    {
        $project = $milestone->project()->withTrashed()->firstOrFail();
        abort_unless(! $project->trashed() && Gate::forUser($actor)->allows('deleteProgress', $project), 403);

        DB::transaction(fn () => $milestone->delete());
    }

    /** @param  array<string, mixed>  $data */
    public function createChecklistItem(ClientProject $project, User $actor, array $data): ClientChecklistItem
    {
        abort_unless(! $project->trashed() && Gate::forUser($actor)->allows('createProgress', $project), 403);

        $validated = $this->validateChecklistData($project, $data);

        return DB::transaction(function () use ($project, $validated): ClientChecklistItem {
            $sortOrder = isset($validated['sort_order'])
                ? (int) $validated['sort_order']
                : ((int) $project->checklistItems()->max('sort_order') + 1);

            return ClientChecklistItem::create([
                'client_project_id' => $project->id,
                'client_milestone_id' => filled($validated['client_milestone_id'] ?? null) ? $validated['client_milestone_id'] : null,
                'title' => trim((string) $validated['title']),
                'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
                'sort_order' => max(0, $sortOrder),
                'assignee_id' => filled($validated['assignee_id'] ?? null) ? $validated['assignee_id'] : null,
                'is_completed' => false,
                'buyer_check_status' => ClientChecklistItem::BUYER_CHECK_PENDING,
            ]);
        });
    }

    /** @param  array<string, mixed>  $data */
    public function updateChecklistItem(ClientChecklistItem $item, User $actor, array $data): ClientChecklistItem
    {
        $project = $item->project()->withTrashed()->firstOrFail();
        abort_unless(! $project->trashed() && Gate::forUser($actor)->allows('updateProgress', $project), 403);

        $validated = $this->validateChecklistData($project, $data);

        return DB::transaction(function () use ($item, $validated): ClientChecklistItem {
            $item->update([
                'client_milestone_id' => filled($validated['client_milestone_id'] ?? null) ? $validated['client_milestone_id'] : null,
                'title' => trim((string) $validated['title']),
                'description' => filled($validated['description'] ?? null) ? trim((string) $validated['description']) : null,
                'sort_order' => isset($validated['sort_order']) ? max(0, (int) $validated['sort_order']) : $item->sort_order,
                'assignee_id' => array_key_exists('assignee_id', $validated)
                    ? (filled($validated['assignee_id']) ? $validated['assignee_id'] : null)
                    : $item->assignee_id,
            ]);

            return $item->fresh(['milestone', 'assignee']);
        });
    }

    public function deleteChecklistItem(ClientChecklistItem $item, User $actor): void
    {
        $project = $item->project()->withTrashed()->firstOrFail();
        abort_unless(! $project->trashed() && Gate::forUser($actor)->allows('deleteProgress', $project), 403);

        DB::transaction(fn () => $item->delete());
    }

    public function toggleChecklistCompletion(ClientChecklistItem $item, User $actor, bool $completed): ClientChecklistItem
    {
        $project = $item->project()->withTrashed()->firstOrFail();
        abort_unless(! $project->trashed() && Gate::forUser($actor)->allows('updateProgress', $project), 403);

        return DB::transaction(function () use ($item, $actor, $completed): ClientChecklistItem {
            $locked = ClientChecklistItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

            if ($completed) {
                $payload = [
                    'is_completed' => true,
                    'completed_at' => now('UTC'),
                    'completed_by' => $actor->id,
                ];
                if ($locked->buyer_check_status === ClientChecklistItem::BUYER_CHECK_NEEDS_REVISION) {
                    $payload['buyer_check_status'] = ClientChecklistItem::BUYER_CHECK_PENDING;
                    $payload['buyer_checked_at'] = null;
                    $payload['buyer_checked_by'] = null;
                    $payload['buyer_check_note'] = null;
                }
                $locked->forceFill($payload)->save();
            } else {
                $locked->forceFill([
                    'is_completed' => false,
                    'completed_at' => null,
                    'completed_by' => null,
                    'buyer_check_status' => ClientChecklistItem::BUYER_CHECK_PENDING,
                    'buyer_checked_at' => null,
                    'buyer_checked_by' => null,
                    'buyer_check_note' => null,
                ])->save();
            }

            return $locked->fresh(['milestone', 'assignee', 'completer', 'buyerChecker']);
        });
    }

    public function buyerCheckItem(
        ClientChecklistItem $item,
        User $buyer,
        string $status,
        ?string $note = null,
    ): ClientChecklistItem {
        if (! in_array($status, [ClientChecklistItem::BUYER_CHECK_VERIFIED, ClientChecklistItem::BUYER_CHECK_NEEDS_REVISION], true)) {
            throw ValidationException::withMessages(['status' => __('client.buyer_check_status_invalid')]);
        }

        $cleanNote = filled($note) ? trim((string) $note) : null;
        if ($status === ClientChecklistItem::BUYER_CHECK_NEEDS_REVISION) {
            Validator::make(['note' => $cleanNote], [
                'note' => ['required', 'string', 'min:3', 'max:2000'],
            ], [], ['note' => __('client.revision_note')])->validate();
        } elseif ($cleanNote !== null && mb_strlen($cleanNote) > 2000) {
            throw ValidationException::withMessages(['note' => __('validation.max.string', ['attribute' => __('client.revision_note'), 'max' => 2000])]);
        }

        [$updated, $project] = DB::transaction(function () use ($item, $buyer, $status, $cleanNote): array {
            $lockedItem = ClientChecklistItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
            $lockedProject = ClientProject::query()
                ->whereKey($lockedItem->client_project_id)
                ->lockForUpdate()
                ->with(['status', 'assignees'])
                ->firstOrFail();

            abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $lockedProject), 403);

            if (! $lockedItem->is_completed) {
                throw ValidationException::withMessages(['checklist' => __('client.checklist_must_be_completed_first')]);
            }

            $lockedItem->forceFill([
                'buyer_check_status' => $status,
                'buyer_checked_at' => now('UTC'),
                'buyer_checked_by' => $buyer->id,
                'buyer_check_note' => $cleanNote,
            ])->save();

            if ($status === ClientChecklistItem::BUYER_CHECK_NEEDS_REVISION) {
                $summary = '['.$lockedItem->title.'] '.$cleanNote;
                $this->recordRevisionRound(
                    $lockedProject,
                    $buyer,
                    Str::limit($summary, 2000),
                    $lockedItem->client_milestone_id,
                    null,
                );

                if ($lockedItem->client_milestone_id) {
                    $revStatusId = ClientMilestoneStatus::query()->where('code', 'revision_requested')->value('id');
                    if ($revStatusId) {
                        $milestone = ClientMilestone::query()->whereKey($lockedItem->client_milestone_id)->first();
                        if ($milestone && $milestone->milestone_status_id !== $revStatusId) {
                            $milestone->forceFill(['milestone_status_id' => $revStatusId])->save();
                        }
                    }
                }
            }

            return [$lockedItem->fresh(['milestone', 'assignee', 'completer', 'buyerChecker']), $lockedProject->fresh(['assignees', 'creator'])];
        });

        $this->notifyTeamOnProgressEvent(
            $project,
            $buyer,
            $status === ClientChecklistItem::BUYER_CHECK_VERIFIED ? 'success' : 'warning',
            $status === ClientChecklistItem::BUYER_CHECK_VERIFIED ? 'client.notify_checklist_verified_title' : 'client.notify_checklist_revision_title',
            $status === ClientChecklistItem::BUYER_CHECK_VERIFIED ? 'client.notify_checklist_verified_body' : 'client.notify_checklist_revision_body',
            ['code' => $project->code, 'item' => $updated->title, 'buyer' => $buyer->name],
            $updated->assignee_id,
        );

        return $updated;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, UploadedFile>  $files
     */
    public function createProgressUpdate(
        ClientProject $project,
        User $actor,
        array $data,
        array $files = [],
    ): ClientProgressUpdate {
        abort_unless(! $project->trashed() && Gate::forUser($actor)->allows('createProgress', $project), 403);

        $validated = Validator::make($data, [
            'title' => ['required', 'string', 'max:255'],
            'body_markdown' => ['required', 'string', 'max:20000'],
            'client_milestone_id' => ['nullable', 'uuid'],
            'preview_url' => ['nullable', 'string', 'max:500', function (string $attribute, mixed $value, \Closure $fail): void {
                if (filled($value) && ! ClientProgressUpdate::isSafePreviewUrl((string) $value)) {
                    $fail(__('client.preview_url_invalid'));
                }
            }],
            'requires_buyer_check' => ['boolean'],
        ])->validate();

        $milestoneId = $this->resolveProjectMilestoneId($project, $validated['client_milestone_id'] ?? null);

        $update = DB::transaction(function () use ($project, $actor, $validated, $milestoneId, $files): ClientProgressUpdate {
            $created = ClientProgressUpdate::create([
                'client_project_id' => $project->id,
                'client_milestone_id' => $milestoneId,
                'author_id' => $actor->id,
                'title' => trim((string) $validated['title']),
                'body_markdown' => trim((string) $validated['body_markdown']),
                'preview_url' => filled($validated['preview_url'] ?? null) ? trim((string) $validated['preview_url']) : null,
                'requires_buyer_check' => (bool) ($validated['requires_buyer_check'] ?? false),
                'published_at' => now('UTC'),
            ]);

            foreach ($files as $file) {
                if ($file instanceof UploadedFile) {
                    $this->attachments->store($file, $project, $created, $actor, isInternal: false);
                }
            }

            return $created->fresh(['author', 'milestone', 'attachments']);
        });

        $this->notifyBuyersOnUpdate($project, $actor, $update);
        $this->notifyLeadOnCollaboratorAction($project, $actor, 'client.notify_progress_posted_title', 'client.notify_progress_posted_body', [
            'code' => $project->code,
            'title' => $update->title,
            'actor' => $actor->name,
        ]);

        return $update;
    }

    public function deleteProgressUpdate(ClientProgressUpdate $update, User $actor): void
    {
        $project = $update->project()->withTrashed()->firstOrFail();
        abort_unless(! $project->trashed() && Gate::forUser($actor)->allows('deleteProgress', $project), 403);

        DB::transaction(fn () => $update->delete());
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    public function postComment(
        Model $target,
        User $actor,
        string $body,
        bool $isInternal = false,
        bool $isRevisionRequest = false,
        array $files = [],
    ): ClientProgressComment {
        abort_unless($actor->is_active && ! $actor->trashed(), 403);

        [$project, $milestoneId] = $this->resolveCommentTarget($target);

        $cleanBody = trim($body);
        Validator::make(['body' => $cleanBody], [
            'body' => ['required', 'string', 'min:1', 'max:10000'],
        ], [], ['body' => __('client.comment_body')])->validate();

        $isBuyer = $actor->can('client_portal.access') && ! $actor->can('dashboard.access');

        if ($isBuyer) {
            // Strict server-side anti-leak enforcement: buyer input can never create internal notes or internal files.
            $isInternal = false;
            abort_unless(Gate::forUser($actor)->allows('accessAsBuyer', $project), 403);
            if ($target instanceof ClientProgressUpdate || $target instanceof ClientMilestone) {
                abort_if($target->trashed(), 404);
            }
        } else {
            abort_unless(! $project->trashed() && $actor->can('dashboard.access'), 403);
            if ($isInternal) {
                abort_unless(Gate::forUser($actor)->allows('postInternalNote', $project), 403);
            } else {
                abort_unless(Gate::forUser($actor)->allows('commentProgress', $project), 403);
            }
            $isRevisionRequest = false;
        }

        $comment = DB::transaction(function () use ($target, $project, $milestoneId, $actor, $cleanBody, $isInternal, $isRevisionRequest, $isBuyer, $files): ClientProgressComment {
            $created = ClientProgressComment::create([
                'client_project_id' => $project->id,
                'commentable_type' => $target->getMorphClass(),
                'commentable_id' => $target->getKey(),
                'author_id' => $actor->id,
                'body' => $cleanBody,
                'is_internal' => $isInternal,
                'is_revision_request' => $isBuyer && $isRevisionRequest,
            ]);

            foreach ($files as $file) {
                if ($file instanceof UploadedFile) {
                    $this->attachments->store($file, $project, $created, $actor, isInternal: $isInternal);
                }
            }

            if ($isBuyer && $isRevisionRequest) {
                $lockedProject = ClientProject::query()
                    ->whereKey($project->getKey())
                    ->lockForUpdate()
                    ->with('status')
                    ->firstOrFail();

                $this->recordRevisionRound(
                    $lockedProject,
                    $actor,
                    Str::limit($cleanBody, 2000),
                    $milestoneId,
                    $created->id,
                );
            }

            return $created->fresh(['author', 'attachments', 'revision']);
        });

        if ($isBuyer) {
            $this->notifyTeamOnProgressEvent(
                $project,
                $actor,
                $isRevisionRequest ? 'warning' : 'info',
                $isRevisionRequest ? 'client.notify_revision_requested_title' : 'client.notify_buyer_comment_title',
                $isRevisionRequest ? 'client.notify_revision_requested_body' : 'client.notify_buyer_comment_body',
                ['code' => $project->code, 'buyer' => $actor->name],
            );
        } elseif (! $isInternal) {
            $this->notifyBuyersOnTeamComment($project, $actor);
            $this->notifyLeadOnCollaboratorAction($project, $actor, 'client.notify_team_comment_title', 'client.notify_team_comment_body', [
                'code' => $project->code,
                'actor' => $actor->name,
            ]);
        }

        return $comment;
    }

    /**
     * K11: Only the comment author may edit within 15 minutes of posting and before resolution.
     */
    public function editComment(ClientProgressComment $comment, User $actor, string $newBody): ClientProgressComment
    {
        abort_unless($actor->is_active && ! $actor->trashed(), 403);

        $cleanBody = trim($newBody);
        Validator::make(['body' => $cleanBody], [
            'body' => ['required', 'string', 'min:1', 'max:10000'],
        ], [], ['body' => __('client.comment_body')])->validate();

        return DB::transaction(function () use ($comment, $actor, $cleanBody): ClientProgressComment {
            $locked = ClientProgressComment::query()->whereKey($comment->getKey())->lockForUpdate()->firstOrFail();
            $project = $locked->project()->withTrashed()->firstOrFail();

            $isBuyer = $actor->can('client_portal.access') && ! $actor->can('dashboard.access');
            if ($isBuyer) {
                abort_unless(! $locked->is_internal && Gate::forUser($actor)->allows('accessAsBuyer', $project), 403);
            } else {
                abort_unless(! $project->trashed(), 403);
                $perm = $locked->is_internal ? 'postInternalNote' : 'commentProgress';
                abort_unless(Gate::forUser($actor)->allows($perm, $project), 403);
            }

            abort_unless($locked->author_id === $actor->id, 403);

            if ($locked->resolved_at !== null) {
                throw ValidationException::withMessages(['body' => __('client.comment_edit_resolved_locked')]);
            }

            if (! $locked->isWithinEditWindow()) {
                throw ValidationException::withMessages(['body' => __('client.comment_edit_window_expired')]);
            }

            $locked->forceFill([
                'body' => $cleanBody,
                'edited_at' => now('UTC'),
            ])->save();

            return $locked->fresh(['author', 'attachments', 'resolver']);
        });
    }

    public function resolveComment(ClientProgressComment $comment, User $actor): ClientProgressComment
    {
        $project = $comment->project()->withTrashed()->firstOrFail();
        abort_unless(! $project->trashed() && $actor->is_active && ! $actor->trashed(), 403);

        if ($comment->is_internal) {
            abort_unless(Gate::forUser($actor)->allows('postInternalNote', $project), 403);
        } else {
            $allowed = Gate::forUser($actor)->allows('updateProgress', $project)
                || Gate::forUser($actor)->allows('commentProgress', $project);
            abort_unless($allowed, 403);
        }

        return DB::transaction(function () use ($comment, $actor): ClientProgressComment {
            $locked = ClientProgressComment::query()->whereKey($comment->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->resolved_at === null) {
                $locked->forceFill([
                    'resolved_at' => now('UTC'),
                    'resolved_by' => $actor->id,
                ])->save();
            }

            return $locked->fresh(['author', 'resolver']);
        });
    }

    public function resolveRevision(
        ClientProjectRevision $revision,
        User $actor,
        ?string $note = null,
    ): ClientProjectRevision {
        $project = $revision->project()->withTrashed()->firstOrFail();
        abort_unless(! $project->trashed() && Gate::forUser($actor)->allows('updateProgress', $project), 403);

        $cleanNote = filled($note) ? trim((string) $note) : null;
        if ($cleanNote !== null && mb_strlen($cleanNote) > 2000) {
            throw ValidationException::withMessages([
                'resolution_note' => __('validation.max.string', ['attribute' => __('client.resolution_note'), 'max' => 2000]),
            ]);
        }

        return DB::transaction(function () use ($revision, $actor, $cleanNote): ClientProjectRevision {
            $locked = ClientProjectRevision::query()->whereKey($revision->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->resolved_at === null) {
                $locked->forceFill([
                    'resolved_at' => now('UTC'),
                    'resolved_by' => $actor->id,
                    'resolution_note' => $cleanNote,
                ])->save();
            }

            if ($locked->source_comment_id) {
                $source = ClientProgressComment::query()->whereKey($locked->source_comment_id)->first();
                if ($source && $source->resolved_at === null) {
                    $source->forceFill([
                        'resolved_at' => now('UTC'),
                        'resolved_by' => $actor->id,
                    ])->save();
                }
            }

            return $locked->fresh(['milestone', 'requester', 'resolver', 'sourceComment']);
        });
    }

    /**
     * Clean UI badge label + tone for comment/update sender without exposing raw role names.
     *
     * @return array{label: string, tone: string}
     */
    public function authorRoleBadge(?User $author, ClientProject $project): array
    {
        if (! $author) {
            return ['label' => __('admin.system'), 'tone' => 'gray'];
        }

        if ($author->can('client_portal.access') && ! $author->can('dashboard.access')) {
            return ['label' => __('client.role_badge_buyer'), 'tone' => 'info'];
        }

        $assignees = $project->relationLoaded('assignees') ? $project->assignees : $project->assignees()->get();
        $assignee = $assignees->firstWhere('id', $author->id);

        if ($assignee) {
            if ((bool) ($assignee->pivot?->is_primary ?? false)) {
                return ['label' => __('client.lead_pic'), 'tone' => 'primary'];
            }

            $customLabel = trim((string) ($assignee->pivot?->project_role_label ?? ''));

            return [
                'label' => $customLabel !== '' ? $customLabel : __('client.role_badge_developer'),
                'tone' => 'gray',
            ];
        }

        return ['label' => __('client.role_badge_admin_gavreka'), 'tone' => 'warning'];
    }

    /**
     * Records a new revision round under project lock, incrementing revision_count
     * and transitioning project status `in_review` -> `revision` when allowed by master transitions.
     */
    private function recordRevisionRound(
        ClientProject $lockedProject,
        User $buyer,
        string $summary,
        ?string $milestoneId,
        ?string $sourceCommentId,
    ): ClientProjectRevision {
        $maxExistingRound = (int) ClientProjectRevision::withTrashed()
            ->where('client_project_id', $lockedProject->id)
            ->max('round_number');

        $nextRound = max((int) $lockedProject->revision_count, $maxExistingRound) + 1;

        $revision = ClientProjectRevision::create([
            'client_project_id' => $lockedProject->id,
            'client_milestone_id' => $milestoneId,
            'source_comment_id' => $sourceCommentId,
            'round_number' => $nextRound,
            'summary' => $summary,
            'requested_by' => $buyer->id,
        ]);

        $lockedProject->revision_count = $nextRound;

        // If currently in_review and buyer transition to revision is active, update status automatically.
        $lockedProject->loadMissing('status');
        if ($lockedProject->status?->code === 'in_review') {
            $revisionStatus = ClientProjectStatus::query()->where('code', 'revision')->where('is_active', true)->first();
            if ($revisionStatus) {
                $transitionAllowed = ClientProjectStatusTransition::query()
                    ->where('from_status_id', $lockedProject->client_project_status_id)
                    ->where('to_status_id', $revisionStatus->id)
                    ->whereIn('allowed_actor', ['buyer', 'both'])
                    ->exists();

                if ($transitionAllowed) {
                    $lockedProject->client_project_status_id = $revisionStatus->id;
                    $lockedProject->transitionActor = $buyer;
                }
            }
        }

        $lockedProject->save();
        $lockedProject->transitionActor = null;

        return $revision;
    }

    /** @return array{0: ClientProject, 1: ?string} */
    private function resolveCommentTarget(Model $target): array
    {
        if ($target instanceof ClientProgressUpdate) {
            return [$target->project()->withTrashed()->firstOrFail(), $target->client_milestone_id];
        }
        if ($target instanceof ClientMilestone) {
            return [$target->project()->withTrashed()->firstOrFail(), $target->id];
        }
        if ($target instanceof ClientProject) {
            return [$target, null];
        }

        throw ValidationException::withMessages(['target' => __('client.comment_target_invalid')]);
    }

    /** @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validateMilestoneData(ClientProject $project, array $data): array
    {
        $assigneeIds = $project->assignees()->pluck('users.id')->all();

        $validated = Validator::make($data, [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'weight_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'due_date' => ['nullable', 'date'],
            'assignee_id' => ['nullable', 'uuid', function (string $attribute, mixed $value, \Closure $fail) use ($assigneeIds): void {
                if (filled($value) && ! in_array((string) $value, $assigneeIds, true)) {
                    $fail(__('client.assignee_must_be_project_member'));
                }
            }],
            'milestone_status_id' => ['nullable', 'uuid', function (string $attribute, mixed $value, \Closure $fail): void {
                if (filled($value) && ! ClientMilestoneStatus::query()->whereKey($value)->where('is_active', true)->exists()) {
                    $fail(__('workflow.missing_status'));
                }
            }],
        ])->validate();

        return $validated;
    }

    /** @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function validateChecklistData(ClientProject $project, array $data): array
    {
        $assigneeIds = $project->assignees()->pluck('users.id')->all();

        $validated = Validator::make($data, [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'client_milestone_id' => ['nullable', 'uuid'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'assignee_id' => ['nullable', 'uuid', function (string $attribute, mixed $value, \Closure $fail) use ($assigneeIds): void {
                if (filled($value) && ! in_array((string) $value, $assigneeIds, true)) {
                    $fail(__('client.assignee_must_be_project_member'));
                }
            }],
        ])->validate();

        $validated['client_milestone_id'] = $this->resolveProjectMilestoneId($project, $validated['client_milestone_id'] ?? null);

        return $validated;
    }

    private function resolveProjectMilestoneId(ClientProject $project, mixed $milestoneId): ?string
    {
        if (! filled($milestoneId)) {
            return null;
        }

        $exists = ClientMilestone::query()
            ->where('client_project_id', $project->id)
            ->whereKey((string) $milestoneId)
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages(['client_milestone_id' => __('client.milestone_not_in_project')]);
        }

        return (string) $milestoneId;
    }

    /** @param  array<string, string>  $params */
    private function notifyTeamOnProgressEvent(
        ClientProject $project,
        User $actor,
        string $tone,
        string $titleKey,
        string $bodyKey,
        array $params,
        ?string $itemAssigneeId = null,
    ): void {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        $project->loadMissing('assignees');
        $recipients = collect();
        if ($primary = $project->primaryAssignee()) {
            $recipients->push($primary);
        } elseif ($project->assignees->isNotEmpty()) {
            $recipients = $recipients->merge($project->assignees);
        }

        if ($itemAssigneeId) {
            if ($assigned = $project->assignees->firstWhere('id', $itemAssigneeId)) {
                $recipients->push($assigned);
            }
        }

        $this->dispatchDatabaseNotifications($recipients, $actor, $tone, $titleKey, $bodyKey, $params);
    }

    private function notifyBuyersOnUpdate(ClientProject $project, User $actor, ClientProgressUpdate $update): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        $project->loadMissing('status');
        if (! (bool) $project->status?->is_visible_to_buyer) {
            return;
        }

        $buyers = $project->buyerAccesses()
            ->whereNotNull('accepted_at')
            ->whereNull('revoked_at')
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter(fn (mixed $u): bool => $u instanceof User && $u->is_active && ! $u->trashed() && $u->can('client_portal.access'));

        $this->dispatchDatabaseNotifications(
            $buyers,
            $actor,
            $update->requires_buyer_check ? 'warning' : 'info',
            'client.notify_progress_posted_title',
            'client.notify_progress_posted_body',
            ['code' => $project->code, 'title' => $update->title, 'actor' => $actor->name],
        );
    }

    private function notifyBuyersOnTeamComment(ClientProject $project, User $actor): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        $project->loadMissing('status');
        if (! (bool) $project->status?->is_visible_to_buyer) {
            return;
        }

        $buyers = $project->buyerAccesses()
            ->whereNotNull('accepted_at')
            ->whereNull('revoked_at')
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter(fn (mixed $u): bool => $u instanceof User && $u->is_active && ! $u->trashed() && $u->can('client_portal.access'));

        $this->dispatchDatabaseNotifications(
            $buyers,
            $actor,
            'info',
            'client.notify_team_comment_title',
            'client.notify_team_comment_body',
            ['code' => $project->code, 'actor' => $actor->name],
        );
    }

    /** @param  array<string, string>  $params */
    private function notifyLeadOnCollaboratorAction(
        ClientProject $project,
        User $actor,
        string $titleKey,
        string $bodyKey,
        array $params,
    ): void {
        if (! Schema::hasTable('notifications') || ! Gate::forUser($actor)->allows('isActiveCollaborator', $project)) {
            return;
        }

        $project->loadMissing('assignees');
        $lead = $project->primaryAssignee();
        if (! $lead) {
            return;
        }

        $this->dispatchDatabaseNotifications(collect([$lead]), $actor, 'info', $titleKey, $bodyKey, $params);
    }

    /**
     * @param  Collection<int, mixed>  $recipients
     * @param  array<string, string>  $params
     */
    private function dispatchDatabaseNotifications(
        Collection $recipients,
        User $actor,
        string $tone,
        string $titleKey,
        string $bodyKey,
        array $params,
    ): void {
        $recipients
            ->filter(fn (mixed $u): bool => $u instanceof User && $u->is_active && ! $u->trashed() && $u->id !== $actor->id)
            ->unique('id')
            ->each(function (User $recipient) use ($tone, $titleKey, $bodyKey, $params): void {
                $locale = Locales::supports($recipient->locale) ? $recipient->locale : Locales::default();
                $notification = Notification::make()
                    ->title(__($titleKey, [], $locale))
                    ->body(__($bodyKey, $params, $locale));

                if ($tone === 'success') {
                    $notification->success();
                } elseif ($tone === 'warning') {
                    $notification->warning();
                } else {
                    $notification->info();
                }

                $notification->sendToDatabase($recipient);
            });
    }
}
