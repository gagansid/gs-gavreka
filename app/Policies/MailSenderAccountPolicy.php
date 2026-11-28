<?php

namespace App\Policies;

use App\Models\MailSenderAccount;
use App\Models\User;

class MailSenderAccountPolicy
{
    private function permitted(User $user): bool
    {
        return $user->is_active && ! $user->trashed() && $user->can('dashboard.access') && $user->can('settings.email.update');
    }

    public function viewAny(User $user): bool
    {
        return $this->permitted($user);
    }

    public function view(User $user, MailSenderAccount $account): bool
    {
        return $this->permitted($user);
    }

    public function create(User $user): bool
    {
        return $this->permitted($user);
    }

    public function update(User $user, MailSenderAccount $account): bool
    {
        return $this->permitted($user);
    }

    public function delete(User $user, MailSenderAccount $account): bool
    {
        return $this->permitted($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->permitted($user);
    }

    public function restore(User $user, MailSenderAccount $account): bool
    {
        return $this->permitted($user);
    }

    public function forceDelete(User $user, MailSenderAccount $account): bool
    {
        return $this->permitted($user) && $account->trashed() && $user->can('queues.force_delete');
    }
}
