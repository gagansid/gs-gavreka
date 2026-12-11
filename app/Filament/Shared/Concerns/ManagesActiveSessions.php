<?php

namespace App\Filament\Shared\Concerns;

use App\Services\ActiveSessionManager;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;

/**
 * Shared Livewire actions and UI section for inspecting active device sessions,
 * disconnecting individual devices, signing out of all other browsers, and
 * viewing recent authentication security events across both /admin and /client.
 */
trait ManagesActiveSessions
{
    public function getActiveSessionsContentComponent(): Component
    {
        return Section::make(__('security.sessions_section'))
            ->description(__('security.sessions_section_desc'))
            ->icon(Heroicon::OutlinedComputerDesktop)
            ->extraAttributes(['class' => 'gv-sessions-card'])
            ->schema([
                View::make('filament.account-security-sessions')
                    ->viewData(fn (): array => $this->activeSessionsViewData()),
                Actions::make([
                    $this->revokeOtherSessionsAction(),
                ])->extraAttributes(['class' => 'gv-mfa-actions']),
            ]);
    }

    public function revokeSingleSessionAction(): Action
    {
        return Action::make('revokeSingleSession')
            ->label(__('security.revoke_device'))
            ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
            ->color('danger')
            ->requiresConfirmation()
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedArrowRightStartOnRectangle)
            ->modalHeading(__('security.revoke_device_heading'))
            ->modalDescription(__('security.revoke_device_desc'))
            ->modalSubmitActionLabel(__('security.revoke_device_confirm'))
            ->rateLimit(15)
            ->action(function (array $arguments): void {
                $token = trim((string) ($arguments['token'] ?? ''));
                $user = $this->freshUser();
                $revoked = app(ActiveSessionManager::class)->revokeSingleSession(
                    actor: $user,
                    target: $user,
                    sessionToken: $token,
                    currentSessionId: session()->getId(),
                );

                if (! $revoked) {
                    Notification::make()
                        ->warning()
                        ->title(__('security.device_revoke_skipped'))
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title(__('security.device_revoked_notice'))
                    ->send();
            });
    }

    public function revokeOtherSessionsAction(): Action
    {
        return Action::make('revokeOtherSessions')
            ->label(__('security.revoke_other_sessions'))
            ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
            ->color('danger')
            ->outlined()
            ->size('sm')
            ->modalWidth(Width::Medium)
            ->modalIcon(Heroicon::OutlinedArrowRightStartOnRectangle)
            ->modalHeading(__('security.revoke_other_sessions_heading'))
            ->modalDescription(__('security.revoke_other_sessions_desc'))
            ->schema([
                TextInput::make('password')
                    ->label(__('fields.current_password'))
                    ->currentPassword(guard: Filament::getAuthGuard())
                    ->password()
                    ->revealable()
                    ->required()
                    ->dehydrated(false),
            ])
            ->modalSubmitActionLabel(__('security.revoke_other_sessions'))
            ->rateLimit(5)
            ->action(function (): void {
                $count = app(ActiveSessionManager::class)->revokeOtherSessions(
                    user: $this->freshUser(),
                    currentSessionId: session()->getId(),
                );

                Notification::make()
                    ->success()
                    ->title(__('security.other_sessions_revoked_notice', ['count' => $count]))
                    ->send();
            });
    }

    /**
     * @return array<string, mixed>
     */
    protected function activeSessionsViewData(): array
    {
        $manager = app(ActiveSessionManager::class);
        $user = $this->freshUser();

        return [
            'isDatabaseDriver' => $manager->isDatabaseDriver(),
            'sessions' => $manager->listForUser($user, session()->getId()),
            'recentEvents' => $manager->recentSecurityEvents($user, 6),
        ];
    }
}
