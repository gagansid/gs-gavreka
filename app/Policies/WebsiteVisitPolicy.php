<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WebsiteVisit;

class WebsiteVisitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->can('dashboard.access') && $user->can('analytics.view');
    }

    public function view(User $user, WebsiteVisit $visit): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, WebsiteVisit $visit): bool
    {
        return false;
    }

    public function delete(User $user, WebsiteVisit $visit): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
