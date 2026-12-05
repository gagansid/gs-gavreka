<?php

namespace App\Policies;

use App\Models\ClientProject;
use App\Models\User;

/**
 * Strict 3-way isolation policy for client projects:
 * 1) Internal team (assigned PIC/Developer vs Admin collaborator vs Read-only Supervisor).
 * 2) Financial segregation (client_projects.view_financials separates Developers from RAB/amounts).
 * 3) Buyer anti-IDOR (active accepted, non-revoked membership on non-draft, non-trashed project).
 *
 * No Owner global bypass and no role-name hardcoding.
 */
class ClientProjectPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_projects.view');
    }

    public function view(User $user, ClientProject $project): bool
    {
        return $this->viewAny($user)
            && ($user->can('client_projects.view_all') || $this->isAssignee($user, $project));
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_projects.create');
    }

    public function update(User $user, ClientProject $project): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_projects.update')
            && ($user->can('client_projects.collaborate_all') || $this->isAssignee($user, $project));
    }

    public function delete(User $user, ClientProject $project): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_projects.delete')
            && ($user->can('client_projects.collaborate_all') || $this->isAssignee($user, $project));
    }

    public function restore(User $user, ClientProject $project): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_projects.restore')
            && ($user->can('client_projects.collaborate_all') || $this->isAssignee($user, $project));
    }

    public function forceDelete(User $user, ClientProject $project): bool
    {
        return $project->trashed()
            && $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_projects.force_delete')
            && ($user->can('client_projects.collaborate_all') || $this->isAssignee($user, $project));
    }

    public function assignTeam(User $user, ClientProject $project): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_projects.assign_team')
            && ($user->can('client_projects.collaborate_all') || $this->isAssignee($user, $project));
    }

    public function transition(User $user, ClientProject $project): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_projects.transition')
            && ($user->can('client_projects.collaborate_all') || $this->isAssignee($user, $project));
    }

    public function viewFinancials(User $user, ClientProject $project): bool
    {
        return $user->can('client_projects.view_financials') && $this->view($user, $project);
    }

    public function manageFinancials(User $user, ClientProject $project): bool
    {
        return $user->can('client_projects.view_financials') && $this->update($user, $project);
    }

    public function inviteBuyer(User $user, ClientProject $project): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_invitations.create')
            && ($user->can('client_projects.collaborate_all') || $this->isAssignee($user, $project));
    }

    public function viewProgress(User $user, ClientProject $project): bool
    {
        return $this->view($user, $project) && $user->can('client_progress.view');
    }

    public function createProgress(User $user, ClientProject $project): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_progress.create')
            && ($user->can('client_projects.collaborate_all') || $this->isAssignee($user, $project));
    }

    public function updateProgress(User $user, ClientProject $project): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_progress.update')
            && ($user->can('client_projects.collaborate_all') || $this->isAssignee($user, $project));
    }

    public function deleteProgress(User $user, ClientProject $project): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_progress.delete')
            && ($user->can('client_projects.collaborate_all') || $this->isAssignee($user, $project));
    }

    public function commentProgress(User $user, ClientProject $project): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_progress.comment')
            && ($user->can('client_projects.collaborate_all') || $this->isAssignee($user, $project));
    }

    public function viewInternalNotes(User $user, ClientProject $project): bool
    {
        return $this->view($user, $project) && $user->can('client_progress.internal_note');
    }

    public function postInternalNote(User $user, ClientProject $project): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_progress.internal_note')
            && ($user->can('client_projects.collaborate_all') || $this->isAssignee($user, $project));
    }

    public function viewReviews(User $user, ClientProject $project): bool
    {
        return $this->view($user, $project)
            && $user->can('client_reviews.view')
            && ($user->can('client_reviews.view_all') || $this->isAssignee($user, $project));
    }

    public function replyReview(User $user, ClientProject $project): bool
    {
        return $this->view($user, $project)
            && $user->can('client_reviews.reply')
            && ($user->can('client_reviews.view_all') || $this->isAssignee($user, $project));
    }

    public function moderateReview(User $user, ClientProject $project): bool
    {
        return $this->view($user, $project)
            && $user->can('client_reviews.moderate')
            && ($user->can('client_reviews.view_all') || $this->isAssignee($user, $project));
    }

    public function accessAsBuyer(User $user, ClientProject $project): bool
    {
        if (! $user->is_active || $user->trashed() || ! $user->can('client_portal.access') || $user->can('dashboard.access')) {
            return false;
        }

        if ($project->trashed()) {
            return false;
        }

        $project->loadMissing('status');
        if (! (bool) $project->status?->is_visible_to_buyer) {
            return false;
        }

        // Always query live membership so instant buyer revocation is never bypassed by stale loaded relations.
        return $project->buyerAccesses()
            ->where('user_id', $user->id)
            ->whereNotNull('accepted_at')
            ->whereNull('revoked_at')
            ->exists();
    }

    public function isActiveCollaborator(User $user, ClientProject $project): bool
    {
        return $user->can('client_projects.collaborate_all') && ! $this->isAssignee($user, $project);
    }

    private function isAssignee(User $user, ClientProject $project): bool
    {
        if ($project->relationLoaded('assignees')) {
            return $project->assignees->contains('id', $user->id);
        }

        return $project->assignees()->whereKey($user->id)->exists();
    }
}
