<?php

namespace App\Providers\Filament;

use App\Filament\Client\Pages\Auth\ClientLogin;
use App\Filament\Client\Pages\Auth\ClientRequestPasswordReset;
use App\Filament\Client\Pages\Auth\ClientResetPassword;
use App\Filament\Client\Pages\ClientDashboard;
use App\Filament\Client\Pages\ClientProfile;
use App\Filament\Shared\Theme;
use App\Http\Middleware\EnforceDomainSurface;
use App\Http\Middleware\WebsiteContext;
use App\Services\SiteSettings;
use App\Support\Favicon;
use App\Support\SurfaceDomains;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class ClientPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $clientDomain = SurfaceDomains::clientDomain();

        $panel = $panel->id('client');
        if ($clientDomain !== null) {
            $panel->domain($clientDomain)->path('');
        } else {
            $panel->path('client');
        }

        return $panel
            ->login(ClientLogin::class)
            ->passwordReset(ClientRequestPasswordReset::class, ClientResetPassword::class)
            ->profile(ClientProfile::class, isSimple: false)
            // K13: 2FA is optional for buyers and never forced by admin require_2fa.
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()->brandName('Gavreka')], isRequired: false)
            ->brandName('Gavreka')
            ->brandLogo(fn () => view('filament.brand-logo'))
            ->brandLogoHeight('2rem')
            ->favicon(fn () => Favicon::url())
            ->font('Plus Jakarta Sans')
            ->colors(fn () => Theme::colors())
            ->darkMode()
            ->themeSwitcher(false)
            ->defaultThemeMode(ThemeMode::Light)
            ->bootUsing(fn (Panel $panel) => $panel->defaultThemeMode(match (app(SiteSettings::class)->get('theme_mode', 'light')) {
                'dark' => ThemeMode::Dark,
                'system' => ThemeMode::System,
                default => ThemeMode::Light,
            }))
            ->sidebarWidth('min(252px, 25vw)')
            ->collapsedSidebarWidth('4rem')
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth(Width::Full)
            ->spa()
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->databaseTransactions()
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->globalSearch(false)
            ->discoverResources(in: app_path('Filament/Client/Resources'), for: 'App\\Filament\\Client\\Resources')
            ->discoverPages(in: app_path('Filament/Client/Pages'), for: 'App\\Filament\\Client\\Pages')
            ->discoverWidgets(in: app_path('Filament/Client/Widgets'), for: 'App\\Filament\\Client\\Widgets')
            ->pages([ClientDashboard::class])
            ->navigationItems([
                NavigationItem::make('profile')
                    ->label(fn (): string => __('ui.profile_security'))
                    ->icon(Heroicon::OutlinedUserCircle)
                    ->sort(90)
                    ->url(fn (): string => (string) filament()->getProfileUrl())
                    ->isActiveWhen(fn (): bool => request()->routeIs('filament.client.auth.profile')),
            ])
            ->userMenuItems([
                'profile' => Action::make('profile')
                    ->label(__('ui.profile_security'))
                    ->icon('heroicon-o-user-circle')
                    ->url(fn () => filament()->getProfileUrl()),
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.theme-variables'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.admin-assets'))
            ->renderHook(PanelsRenderHook::SIDEBAR_START, fn () => view('filament.sidebar-resize'))
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn () => view('filament.client-workspace'))
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.topbar-tools'))
            ->renderHook(PanelsRenderHook::FOOTER, fn () => view('filament.footer'))
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
                EnforceDomainSurface::class,
                WebsiteContext::class,
            ])
            ->authMiddleware([Authenticate::class]);
    }
}
