<?php

namespace App\Policies;

use App\Models\QueueChannel;
use App\Models\User;

class QueueChannelPolicy
{
    private function active(User $user): bool
    {
        return $user->is_active && ! $user->trashed() && $user->can('dashboard.access');
    }

    public function viewAny(User $user): bool
    {
        return $this->active($user) && ($user->can('queues.manage') || $user->can('queues.view'));
    }

    public function view(User $user, QueueChannel $channel): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->active($user) && $user->can('queues.manage');
    }

    public function update(User $user, QueueChannel $channel): bool
    {
        return $this->active($user) && $user->can('queues.manage');
    }

    public function delete(User $user, QueueChannel $channel): bool
    {
        return $this->active($user) && $user->can('queues.manage') && ! $channel->is_system && ! in_array($channel->code, QueueChannel::CORE, true);
    }

    public function restore(User $user, QueueChannel $channel): bool
    {
        return $this->active($user) && $user->can('queues.manage');
    }

    public function forceDelete(User $user, QueueChannel $channel): bool
    {
        return $this->active($user) && $channel->trashed() && $user->can('queues.manage') && $user->can('queues.force_delete') && ! $channel->is_system;
    }
}
