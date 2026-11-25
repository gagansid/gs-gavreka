<?php

namespace App\Http\Controllers\Admin;

use App\Services\AccountVerificationService;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;

class VerifyEmailLinkController
{
    public function __invoke(string $token, AccountVerificationService $service): RedirectResponse
    {
        $user = $service->verifyEmailToken($token);

        if ($user !== null) {
            Notification::make()
                ->success()
                ->title(__('security.email_verified_success'))
                ->send();
        } else {
            Notification::make()
                ->danger()
                ->title(__('security.verification_link_invalid'))
                ->send();
        }

        $panel = Filament::getPanel('admin');

        return redirect()->to(auth()->check() ? ($panel->getProfileUrl() ?? '/admin/profile') : $panel->getLoginUrl());
    }
}
