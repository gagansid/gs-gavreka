<?php

namespace App\Policies;

use App\Models\ClientPaymentTerm;
use App\Models\ClientProject;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Payment term isolation policy (K4 + multi-PIC + anti-IDOR).
 * Developers without client_payments.view are blocked from every payment action.
 */
class ClientPaymentTermPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_payments.view');
    }

    public function view(User $user, ClientPaymentTerm $term): bool
    {
        if (! $this->viewAny($user)) {
            return false;
        }

        if ($user->can('client_payments.view_all')) {
            return true;
        }

        return $this->isProjectAssignee($user, $term);
    }

    public function create(User $user): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_payments.create');
    }

    public function createForProject(User $user, ClientProject $project): bool
    {
        return $this->create($user)
            && ! $project->trashed()
            && ($user->can('client_payments.view_all') || $user->can('client_projects.collaborate_all') || $project->isAssignedTo($user));
    }

    public function update(User $user, ClientPaymentTerm $term): bool
    {
        if ($term->isPaid() || $term->isRefunded()) {
            return false;
        }

        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_payments.update')
            && ($user->can('client_payments.view_all') || $user->can('client_projects.collaborate_all') || $this->isProjectAssignee($user, $term));
    }

    public function delete(User $user, ClientPaymentTerm $term): bool
    {
        if ($term->isPaid() || $term->isRefunded() || $term->paid_at !== null) {
            return false;
        }

        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_payments.delete')
            && ($user->can('client_payments.view_all') || $user->can('client_projects.collaborate_all') || $this->isProjectAssignee($user, $term));
    }

    public function restore(User $user, ClientPaymentTerm $term): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_payments.delete')
            && ($user->can('client_payments.view_all') || $user->can('client_projects.collaborate_all') || $this->isProjectAssignee($user, $term));
    }

    public function forceDelete(User $user, ClientPaymentTerm $term): bool
    {
        if (! $term->trashed() || $term->isPaid() || $term->isRefunded() || $term->paid_at !== null) {
            return false;
        }

        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_payments.delete')
            && $user->can('client_projects.force_delete')
            && ($user->can('client_payments.view_all') || $user->can('client_projects.collaborate_all') || $this->isProjectAssignee($user, $term));
    }

    public function verify(User $user, ClientPaymentTerm $term): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_payments.verify')
            && ($user->can('client_payments.view_all') || $user->can('client_projects.collaborate_all') || $this->isProjectAssignee($user, $term));
    }

    public function refund(User $user, ClientPaymentTerm $term): bool
    {
        return $term->isPaid()
            && $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('client_payments.refund')
            && ($user->can('client_payments.view_all') || $user->can('client_projects.collaborate_all') || $this->isProjectAssignee($user, $term));
    }

    public function remind(User $user, ClientPaymentTerm $term): bool
    {
        if ($term->trashed() || ! $term->isPayable()) {
            return false;
        }

        $project = $term->project;
        if (! $project instanceof ClientProject || $project->trashed()) {
            return false;
        }

        $project->loadMissing('status');
        if (! (bool) $project->status?->is_visible_to_buyer) {
            return false;
        }

        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && ($user->can('client_payments.update') || $user->can('client_payments.verify') || $user->can('client_payments.create'))
            && ($user->can('client_payments.view_all') || $user->can('client_projects.collaborate_all') || $this->isProjectAssignee($user, $term));
    }

    public function accessAsBuyer(User $user, ClientPaymentTerm $term): bool
    {
        if ($term->trashed()) {
            return false;
        }

        $project = $term->project;
        if (! $project instanceof ClientProject) {
            return false;
        }

        return Gate::forUser($user)->allows('accessAsBuyer', $project);
    }

    private function isProjectAssignee(User $user, ClientPaymentTerm $term): bool
    {
        $project = $term->project;

        return $project instanceof ClientProject && $project->isAssignedTo($user);
    }
}
