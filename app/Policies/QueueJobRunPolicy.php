<?php

namespace App\Policies;

use App\Models\QueueJobRun;
use App\Models\User;

class QueueJobRunPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && ! $user->trashed() && $user->can('dashboard.access') && $user->can('queues.view');
    }

    public function view(User $user, QueueJobRun $run): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function retry(User $user, QueueJobRun $run): bool
    {
        return $this->viewAny($user) && $user->can('queues.retry');
    }

    public function cancel(User $user, QueueJobRun $run): bool
    {
        return $this->viewAny($user) && $user->can('queues.cancel');
    }

    public function dispatch(User $user): bool
    {
        return $this->viewAny($user) && $user->can('queues.dispatch');
    }

    public function delete(User $user, QueueJobRun $run): bool
    {
        return $this->viewAny($user) && $user->can('queues.delete');
    }

    public function deleteAny(User $user): bool
    {
        return $this->viewAny($user) && $user->can('queues.delete');
    }

    public function restore(User $user, QueueJobRun $run): bool
    {
        return $this->viewAny($user) && $user->can('queues.restore');
    }

    public function forceDelete(User $user, QueueJobRun $run): bool
    {
        return $this->viewAny($user) && $run->trashed() && $user->can('queues.force_delete');
    }
}
