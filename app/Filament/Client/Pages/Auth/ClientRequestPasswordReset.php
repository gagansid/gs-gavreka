<?php

namespace App\Filament\Client\Pages\Auth;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;

class ClientRequestPasswordReset extends RequestPasswordReset
{
    protected static string $layout = 'filament.client-auth-layout';
}
