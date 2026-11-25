<?php

namespace App\Policies;

use App\Models\ClientInvitation;
use App\Models\User;

class ClientInvitationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('dashboard.access') && $user->can('client_invitations.view');
    }

    public function view(User $user, ClientInvitation $invitation): bool
    {
        return $this->viewAny($user) && $this->inScope($user, $invitation);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('dashboard.access') && $user->can('client_invitations.create');
    }

    public function resend(User $user, ClientInvitation $invitation): bool
    {
        return $user->is_active
            && $user->can('dashboard.access')
            && $user->can('client_invitations.resend')
            && $this->inScope($user, $invitation);
    }

    public function revoke(User $user, ClientInvitation $invitation): bool
    {
        return $user->is_active
            && $user->can('dashboard.access')
            && $user->can('client_invitations.revoke')
            && $this->inScope($user, $invitation);
    }

    public function update(User $user, ClientInvitation $invitation): bool
    {
        return false;
    }

    public function delete(User $user, ClientInvitation $invitation): bool
    {
        return false;
    }

    public function restore(User $user, ClientInvitation $invitation): bool
    {
        return false;
    }

    public function forceDelete(User $user, ClientInvitation $invitation): bool
    {
        return false;
    }

    private function inScope(User $user, ClientInvitation $invitation): bool
    {
        if ($user->can('client_invitations.view_all')) {
            return true;
        }

        if ($invitation->invited_by === $user->id) {
            return true;
        }

        if (in_array($user->id, (array) ($invitation->assigned_handler_ids ?? []), true)) {
            return true;
        }

        if ($invitation->buyerProfile !== null
            && $invitation->buyerProfile->handlers()->whereKey($user->id)->exists()) {
            return true;
        }

        return $invitation->project !== null
            && $invitation->project->assignees()->whereKey($user->id)->exists();
    }
}
