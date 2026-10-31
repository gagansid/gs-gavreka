<?php

namespace App\Filament\Pages\Auth;

use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class Login extends \Filament\Auth\Pages\Login
{
    protected static string $layout = 'filament.auth-layout';

    public function getSubheading(): string
    {
        return __('ui.login_subheading');
    }

    public function getFormContentComponent(): Component
    {
        return parent::getFormContentComponent()->extraAttributes(['novalidate' => true]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            Grid::make(['default' => 2])->schema([
                $this->getRememberFormComponent(),
                View::make('filament.auth-password-help')->visible(fn () => filament()->hasPasswordReset()),
            ])->extraAttributes(['class' => 'gv-login-options']),
        ]);
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->prefixIcon(Heroicon::OutlinedEnvelope)->placeholder('nama@email.com');
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->hint(null)->prefixIcon(Heroicon::OutlinedLockClosed)->placeholder(__('ui.password'))->revealable();
    }
}
