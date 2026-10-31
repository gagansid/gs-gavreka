<?php

namespace App\Filament\Pages\Auth;

use Filament\Schemas\Components\Component;
use Filament\Support\Icons\Heroicon;

class Login extends \Filament\Auth\Pages\Login
{
    protected static string $layout = 'filament.auth-layout';

    public function getSubheading(): string
    {
        return __('ui.login_subheading');
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->prefixIcon(Heroicon::OutlinedEnvelope)->placeholder('nama@email.com');
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->prefixIcon(Heroicon::OutlinedLockClosed)->placeholder(__('ui.password'))->revealable();
    }
}
