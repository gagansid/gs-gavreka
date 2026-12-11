<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\AccountSecurity;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Auth\RecoverAccount;
use App\Filament\Pages\Auth\RequestPasswordReset;
use App\Filament\Pages\Dashboard;
use App\Filament\Shared\AdminNavigation;
use App\Filament\Shared\NonBlockingFontProvider;
use App\Filament\Shared\Theme;
use App\Http\Middleware\EnforceDomainSurface;
use App\Http\Middleware\RequireConfiguredMfa;
use App\Http\Middleware\RequireVerifiedChannels;
use App\Http\Middleware\WebsiteContext;
use App\Services\SiteSettings;
use App\Support\Brand;
use App\Support\Favicon;
use App\Support\SurfaceDomains;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $adminDomain = SurfaceDomains::adminDomain();

        $panel = $panel->default()->id('admin');
        if ($adminDomain !== null) {
            $panel->domain($adminDomain)->path('');
        } else {
            $panel->path('admin');
        }

        return $panel->login(Login::class)->passwordReset(RequestPasswordReset::class)->profile(AccountSecurity::class, isSimple: false)
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()->brandName(Brand::fallbackName())], isRequired: true)
            ->multiFactorAuthenticationRequiredMiddlewareName(RequireConfiguredMfa::class)
            ->brandName(fn (): string => Brand::name())->brandLogo(fn () => view('filament.brand-logo'))->brandLogoHeight('2rem')->favicon(fn () => Favicon::url())
            ->font('Plus Jakarta Sans', provider: NonBlockingFontProvider::class)->colors(fn () => Theme::colors())->darkMode()->themeSwitcher(false)->defaultThemeMode(ThemeMode::Light)->bootUsing(fn (Panel $panel) => $panel->requiresMultiFactorAuthentication((bool) app(SiteSettings::class)->get('require_2fa', false))->defaultThemeMode(match (app(SiteSettings::class)->get('theme_mode', 'light')) {
                'dark' => ThemeMode::Dark,
                'system' => ThemeMode::System,
                default => ThemeMode::Light,
            }))
            ->sidebarWidth('min(252px, 25vw)')->collapsedSidebarWidth('4rem')->sidebarCollapsibleOnDesktop()->maxContentWidth(Width::Full)
            ->spa()->viteTheme('resources/css/filament/admin/theme.css')->databaseTransactions()
            ->databaseNotifications()->databaseNotificationsPolling('60s')->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([Dashboard::class])
            ->navigationGroups(array_map(fn ($key) => NavigationGroup::make()->label(fn () => __($key)), AdminNavigation::GROUPS))
            ->userMenuItems(['profile' => Action::make('profile')->label(fn () => __('ui.profile_security'))->icon('heroicon-o-user-circle')->url(fn () => filament()->getProfileUrl())])
            ->routes(fn () => Route::get('/account-recovery', RecoverAccount::class)->middleware('guest')->name('auth.account-recovery'))
            ->authenticatedRoutes(fn () => Route::redirect('/my-profile', $adminDomain !== null ? '/profile' : '/admin/profile'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.theme-variables'))
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.admin-assets'))
            ->renderHook(PanelsRenderHook::CONTENT_START, fn () => view('filament.announcement-banner', ['surface' => 'admin']))
            ->renderHook(PanelsRenderHook::SIDEBAR_START, fn () => view('filament.sidebar-resize'))
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn () => view('filament.workspace'))
            ->renderHook(PanelsRenderHook::USER_MENU_BEFORE, fn () => view('filament.topbar-tools'))
            ->renderHook(PanelsRenderHook::FOOTER, fn () => view('filament.footer'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.unsaved-changes-modal'))
            ->middleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, AuthenticateSession::class, ShareErrorsFromSession::class, VerifyCsrfToken::class, SubstituteBindings::class, DisableBladeIconComponents::class, DispatchServingFilamentEvent::class, EnforceDomainSurface::class, WebsiteContext::class])
            ->persistentMiddleware([AuthenticateSession::class, RequireConfiguredMfa::class])
            ->authMiddleware([Authenticate::class, RequireVerifiedChannels::class], isPersistent: true);
    }
}
