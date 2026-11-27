<?php

namespace App\Policies;

use App\Models\SystemErrorLog;
use App\Models\User;

class SystemErrorLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ! $user->trashed() && $user->can('dashboard.access') && $user->can('error_logs.view');
    }

    public function view(User $user, SystemErrorLog $errorLog): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, SystemErrorLog $errorLog): bool
    {
        return $this->viewAny($user) && $user->can('error_logs.update');
    }

    public function resolve(User $user, SystemErrorLog $errorLog): bool
    {
        return $this->viewAny($user) && $user->can('error_logs.resolve');
    }

    public function delete(User $user, SystemErrorLog $errorLog): bool
    {
        return $this->viewAny($user) && $user->can('error_logs.delete');
    }

    public function deleteAny(User $user): bool
    {
        return $this->viewAny($user) && $user->can('error_logs.delete');
    }

    public function restore(User $user, SystemErrorLog $errorLog): bool
    {
        return $this->viewAny($user) && $user->can('error_logs.restore');
    }

    public function forceDelete(User $user, SystemErrorLog $errorLog): bool
    {
        return $this->viewAny($user) && $errorLog->trashed() && $user->can('error_logs.force_delete');
    }
}
