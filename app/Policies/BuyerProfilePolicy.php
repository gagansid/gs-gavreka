<?php

namespace App\Policies;

use App\Models\BuyerProfile;
use App\Models\User;

class BuyerProfilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('dashboard.access') && $user->can('buyers.view');
    }

    public function view(User $user, BuyerProfile $buyer): bool
    {
        return $this->viewAny($user) && $this->canViewBuyer($user, $buyer);
    }

    public function create(User $user): bool
    {
        return $user->is_active && $user->can('dashboard.access') && $user->can('buyers.create');
    }

    public function update(User $user, BuyerProfile $buyer): bool
    {
        return $user->is_active
            && $user->can('dashboard.access')
            && $user->can('buyers.update')
            && $this->canManageBuyer($user, $buyer);
    }

    public function delete(User $user, BuyerProfile $buyer): bool
    {
        return $user->is_active
            && $user->can('dashboard.access')
            && $user->can('buyers.delete')
            && $this->canManageBuyer($user, $buyer);
    }

    public function restore(User $user, BuyerProfile $buyer): bool
    {
        return $user->is_active
            && $user->can('dashboard.access')
            && $user->can('buyers.restore')
            && $this->canManageBuyer($user, $buyer);
    }

    public function forceDelete(User $user, BuyerProfile $buyer): bool
    {
        return $buyer->trashed()
            && $user->is_active
            && $user->can('dashboard.access')
            && $user->can('buyers.force_delete')
            && $this->canManageBuyer($user, $buyer);
    }

    public function assignTeam(User $user, BuyerProfile $buyer): bool
    {
        return $user->is_active
            && $user->can('dashboard.access')
            && $user->can('buyers.assign_team')
            && $this->canManageBuyer($user, $buyer);
    }

    private function canViewBuyer(User $user, BuyerProfile $buyer): bool
    {
        return $user->can('buyers.view_all') || $this->isHandler($user, $buyer);
    }

    private function canManageBuyer(User $user, BuyerProfile $buyer): bool
    {
        return $this->isHandler($user, $buyer)
            || ($user->can('buyers.view_all') && $user->can('client_projects.collaborate_all'));
    }

    private function isHandler(User $user, BuyerProfile $buyer): bool
    {
        return $buyer->handlers()->whereKey($user->id)->exists();
    }
}
