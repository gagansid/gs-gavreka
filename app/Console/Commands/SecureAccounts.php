<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SecureAccounts extends Command
{
    protected $signature = 'gavreka:secure-accounts {--enforce : Require MFA only after all active admins are enrolled}';

    protected $aliases = ['core:secure-accounts'];

    protected $description = 'Safely check MFA enrollment before requiring it; never changes credentials';

    public function handle(): int
    {
        return DB::transaction(function () {
            $admins = User::permission('dashboard.access')->where('is_active', true)->lockForUpdate()->get();
            $owner = $admins->contains(fn ($user) => $user->hasRole('Owner'));
            $ready = $admins->isNotEmpty() && $owner && $admins->every(fn ($user) => filled($user->getAppAuthenticationSecret()) && filled($user->getAppAuthenticationRecoveryCodes()));
            if (! $ready) {
                $this->warn(__('operations.mfa_not_ready'));

                return self::FAILURE;
            }
            if ($this->option('enforce')) {
                app(SiteSettings::class)->put('require_2fa', true, 'security');
            }
            $this->info(__($this->option('enforce') ? 'operations.mfa_enforced' : 'operations.mfa_ready'));

            return self::SUCCESS;
        });
    }
}
