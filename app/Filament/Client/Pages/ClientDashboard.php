<?php

namespace App\Filament\Client\Pages;

use App\Filament\Shared\Concerns\HasIconBreadcrumbs;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ClientDashboard extends Dashboard
{
    use HasIconBreadcrumbs;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.client.dashboard';

    public static function getNavigationLabel(): string
    {
        return __('admin.dashboard');
    }

    public function getTitle(): string|Htmlable
    {
        return __('admin.dashboard');
    }

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        /** @var User $user */
        $user = Filament::auth()->user();
        $profile = $user->buyerProfile;

        $activeProjectsCount = $user->clientProjectMemberships()
            ->whereNotNull('accepted_at')
            ->whereNull('revoked_at')
            ->count();

        $mfaEnabled = filled($user->getAppAuthenticationSecret());

        return [
            'user' => $user,
            'profile' => $profile,
            'activeProjectsCount' => $activeProjectsCount,
            'actionNeededCount' => 0,
            'openInvoicesCount' => 0,
            'mfaEnabled' => $mfaEnabled,
            'profileUrl' => Filament::getProfileUrl(),
        ];
    }
}
