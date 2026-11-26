<?php

namespace App\Policies;

use App\Models\PaymentGateway;
use App\Models\User;

/**
 * Payment gateway configuration policy (K15).
 * Strictly gated by settings.payment.update without Owner global bypass.
 */
class PaymentGatewayPolicy
{
    private function canManage(User $user): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->can('dashboard.access')
            && $user->can('settings.payment.update');
    }

    public function viewAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function view(User $user, PaymentGateway $gateway): bool
    {
        return $this->canManage($user);
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, PaymentGateway $gateway): bool
    {
        return $this->canManage($user);
    }

    public function delete(User $user, PaymentGateway $gateway): bool
    {
        return $this->canManage($user);
    }

    public function restore(User $user, PaymentGateway $gateway): bool
    {
        return $this->canManage($user);
    }

    public function forceDelete(User $user, PaymentGateway $gateway): bool
    {
        return $gateway->trashed() && $this->canManage($user);
    }
}
