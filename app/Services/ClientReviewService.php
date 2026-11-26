<?php

namespace App\Services;

use App\Models\ClientProject;
use App\Models\ClientProjectReview;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Persistence-enforced buyer review workflow:
 * - Only allowed for active buyers on `completed` projects (1 review per buyer per project).
 * - Public testimonial approval requires explicit buyer consent (`allow_public_display = true`).
 * - Approving for public display locks the review against buyer edits (K11) until explicitly unlocked.
 * - Replies require `client_reviews.reply` + project access.
 */
class ClientReviewService
{
    public function __construct(private ClientNotifier $notifier) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function submitByBuyer(ClientProject $project, User $buyer, array $data): ClientProjectReview
    {
        abort_unless(Gate::forUser($buyer)->allows('accessAsBuyer', $project), 403);

        $normalized = [
            'overall_rating' => $data['overall_rating'] ?? null,
            'quality_rating' => filled($data['quality_rating'] ?? null) && (int) $data['quality_rating'] > 0 ? (int) $data['quality_rating'] : null,
            'communication_rating' => filled($data['communication_rating'] ?? null) && (int) $data['communication_rating'] > 0 ? (int) $data['communication_rating'] : null,
            'timeliness_rating' => filled($data['timeliness_rating'] ?? null) && (int) $data['timeliness_rating'] > 0 ? (int) $data['timeliness_rating'] : null,
            'transparency_rating' => filled($data['transparency_rating'] ?? null) && (int) $data['transparency_rating'] > 0 ? (int) $data['transparency_rating'] : null,
            'public_comment' => $this->nullableTrim($data['public_comment'] ?? null),
            'private_feedback' => $this->nullableTrim($data['private_feedback'] ?? null),
            'allow_public_display' => (bool) ($data['allow_public_display'] ?? false),
            'display_name' => $this->nullableTrim($data['display_name'] ?? null),
            'display_role' => $this->nullableTrim($data['display_role'] ?? null),
        ];

        $validated = Validator::make($normalized, [
            'overall_rating' => ['required', 'integer', 'min:1', 'max:5'],
            'quality_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'communication_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'timeliness_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'transparency_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'public_comment' => ['nullable', 'string', 'max:4000'],
            'private_feedback' => ['nullable', 'string', 'max:4000'],
            'allow_public_display' => ['boolean'],
            'display_name' => ['nullable', 'string', 'max:150'],
            'display_role' => ['nullable', 'string', 'max:150'],
        ], [], [
            'overall_rating' => __('client.overall_rating'),
            'quality_rating' => __('client.quality_rating'),
            'communication_rating' => __('client.communication_rating'),
            'timeliness_rating' => __('client.timeliness_rating'),
            'transparency_rating' => __('client.transparency_rating'),
            'public_comment' => __('client.public_comment'),
            'private_feedback' => __('client.private_feedback'),
            'display_name' => __('client.display_name'),
            'display_role' => __('client.display_role'),
        ])->validate();

        [$review, $freshProject] = DB::transaction(function () use ($project, $buyer, $validated): array {
            $lockedProject = ClientProject::query()
                ->whereKey($project->getKey())
                ->lockForUpdate()
                ->with(['status', 'assignees'])
                ->firstOrFail();

            if ($lockedProject->status?->code !== 'completed') {
                throw ValidationException::withMessages([
                    'review' => __('client.review_requires_completed_project'),
                ]);
            }

            $existing = ClientProjectReview::withTrashed()
                ->where('client_project_id', $lockedProject->id)
                ->where('user_id', $buyer->id)
                ->lockForUpdate()
                ->first();

            if ($existing && ! $existing->trashed() && $existing->isLocked()) {
                throw ValidationException::withMessages([
                    'review' => __('client.review_locked_after_approval'),
                ]);
            }

            $allowPublic = (bool) ($validated['allow_public_display'] ?? false);
            $buyerProfile = $buyer->buyerProfile()->first();
            $defaultRole = trim(implode(' · ', array_filter([
                $buyerProfile?->job_title,
                $buyerProfile?->company_name,
            ])));

            $payload = [
                'overall_rating' => (int) $validated['overall_rating'],
                'quality_rating' => $validated['quality_rating'],
                'communication_rating' => $validated['communication_rating'],
                'timeliness_rating' => $validated['timeliness_rating'],
                'transparency_rating' => $validated['transparency_rating'],
                'public_comment' => $validated['public_comment'],
                'private_feedback' => $validated['private_feedback'],
                'allow_public_display' => $allowPublic,
                'display_name' => $validated['display_name'] ?? ($allowPublic ? $buyer->name : null),
                'display_role' => $validated['display_role'] ?? ($allowPublic && $defaultRole !== '' ? mb_substr($defaultRole, 0, 150) : null),
            ];

            if (! $allowPublic) {
                $payload['is_approved_for_public'] = false;
                $payload['approved_by'] = null;
                $payload['approved_at'] = null;
            }

            if ($existing) {
                if ($existing->trashed()) {
                    $existing->restore();
                }
                $existing->fill($payload)->save();
                $saved = $existing->fresh(['buyer', 'approver', 'adminReplier']);
            } else {
                $saved = ClientProjectReview::create(array_merge([
                    'client_project_id' => $lockedProject->id,
                    'user_id' => $buyer->id,
                    'is_approved_for_public' => false,
                ], $payload))->fresh(['buyer', 'approver', 'adminReplier']);
            }

            return [$saved, $lockedProject];
        });

        $this->notifier->notifyReviewSubmitted($freshProject, $review, $buyer);

        return $review;
    }

    public function moderate(ClientProjectReview $review, User $actor, bool $approveForPublic): ClientProjectReview
    {
        abort_unless(Gate::forUser($actor)->allows('moderate', $review), 403);

        return DB::transaction(function () use ($review, $actor, $approveForPublic): ClientProjectReview {
            $locked = ClientProjectReview::query()
                ->whereKey($review->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($approveForPublic && ! $locked->allow_public_display) {
                throw ValidationException::withMessages([
                    'is_approved_for_public' => __('client.review_consent_required_for_approval'),
                ]);
            }

            if ($approveForPublic) {
                $now = now('UTC');
                $locked->forceFill([
                    'is_approved_for_public' => true,
                    'approved_by' => $actor->id,
                    'approved_at' => $now,
                    'locked_at' => $locked->locked_at ?? $now,
                ])->save();
            } else {
                $locked->forceFill([
                    'is_approved_for_public' => false,
                    'approved_by' => null,
                    'approved_at' => null,
                ])->save();
            }

            return $locked->fresh(['buyer', 'approver', 'adminReplier', 'project']);
        });
    }

    public function unlock(ClientProjectReview $review, User $actor): ClientProjectReview
    {
        abort_unless(Gate::forUser($actor)->allows('moderate', $review), 403);

        return DB::transaction(function () use ($review): ClientProjectReview {
            $locked = ClientProjectReview::query()
                ->whereKey($review->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            // Unlocking also clears public approval so any buyer edit requires fresh moderation.
            $locked->forceFill([
                'locked_at' => null,
                'is_approved_for_public' => false,
                'approved_by' => null,
                'approved_at' => null,
            ])->save();

            return $locked->fresh(['buyer', 'approver', 'adminReplier', 'project']);
        });
    }

    public function reply(ClientProjectReview $review, User $actor, string $reply): ClientProjectReview
    {
        abort_unless(Gate::forUser($actor)->allows('reply', $review), 403);

        $cleanReply = trim($reply);
        Validator::make(['admin_reply' => $cleanReply], [
            'admin_reply' => ['required', 'string', 'min:2', 'max:4000'],
        ], [], ['admin_reply' => __('client.admin_reply_label')])->validate();

        $updated = DB::transaction(function () use ($review, $actor, $cleanReply): ClientProjectReview {
            $locked = ClientProjectReview::query()
                ->whereKey($review->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $locked->forceFill([
                'admin_reply' => $cleanReply,
                'admin_replied_by' => $actor->id,
                'admin_replied_at' => now('UTC'),
            ])->save();

            return $locked->fresh(['buyer', 'approver', 'adminReplier', 'project']);
        });

        $this->notifier->notifyReviewReplied($updated, $actor);

        return $updated;
    }

    private function nullableTrim(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }
}
