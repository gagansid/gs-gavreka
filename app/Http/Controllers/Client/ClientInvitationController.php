<?php

namespace App\Http\Controllers\Client;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ClientInvitationService;
use App\Services\SiteSettings;
use App\Support\Favicon;
use App\Support\Locales;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class ClientInvitationController extends Controller
{
    public function show(Request $request, string $token, ClientInvitationService $service): Response
    {
        $invitation = $service->findByPlainToken($token);
        $locale = $this->resolveLocale($request, $invitation?->locale);
        app()->setLocale($locale);

        $state = 'valid';
        $reason = null;

        if ($invitation === null) {
            $state = 'invalid';
            $reason = 'not_found';
        } elseif ($invitation->revoked_at !== null || $invitation->status?->code === 'revoked') {
            $state = 'invalid';
            $reason = 'revoked';
        } elseif ($invitation->accepted_at !== null || $invitation->status?->code === 'accepted') {
            $state = 'invalid';
            $reason = 'accepted';
        } elseif ($invitation->isExpired()) {
            $state = 'invalid';
            $reason = 'expired';
        }

        $authUser = $request->user();
        $clientPanel = Filament::getPanel('client');
        $loginUrl = $clientPanel->getLoginUrl();
        $portalUrl = $clientPanel->getUrl();

        if ($state === 'valid' && $invitation->is_existing_buyer && ! $authUser) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        $accountMismatch = false;
        $staffLoggedIn = false;

        if ($state === 'valid' && $authUser instanceof User) {
            if ($authUser->can('dashboard.access')) {
                $staffLoggedIn = true;
            } elseif ($invitation->is_existing_buyer && strcasecmp($authUser->email, $invitation->email) !== 0) {
                $accountMismatch = true;
            } elseif (! $invitation->is_existing_buyer) {
                $accountMismatch = true;
            }
        }

        $contactEmail = app(SiteSettings::class)->get('contact_email');

        return response()
            ->view('client.invite', [
                'token' => $token,
                'invitation' => $invitation,
                'state' => $state,
                'reason' => $reason,
                'locale' => $locale,
                'locales' => config('gavreka.locales', ['id' => 'Indonesia', 'en' => 'English']),
                'authUser' => $authUser,
                'accountMismatch' => $accountMismatch,
                'staffLoggedIn' => $staffLoggedIn,
                'loginUrl' => $loginUrl,
                'portalUrl' => $portalUrl,
                'contactEmail' => filled($contactEmail) ? (string) $contactEmail : null,
                'faviconUrl' => Favicon::url(),
            ], 200)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store, private');
    }

    public function accept(Request $request, string $token, ClientInvitationService $service): RedirectResponse
    {
        $invitation = $service->findByPlainToken($token);
        $locale = $this->resolveLocale($request, $request->input('locale', $invitation?->locale));
        app()->setLocale($locale);

        if ($invitation === null || ! $invitation->isUsable()) {
            return redirect()
                ->route('client.invite.show', ['token' => $token, 'lang' => $locale])
                ->withErrors(['token' => __('client.invite_invalid_or_expired')]);
        }

        $clientPanel = Filament::getPanel('client');

        if ($invitation->is_existing_buyer) {
            $buyer = $request->user();
            if (! $buyer instanceof User) {
                $request->session()->put('url.intended', route('client.invite.show', ['token' => $token, 'lang' => $locale]));

                return redirect()->to($clientPanel->getLoginUrl());
            }

            try {
                $service->acceptExistingBuyer($token, $buyer);
            } catch (ValidationException $e) {
                return redirect()
                    ->route('client.invite.show', ['token' => $token, 'lang' => $locale])
                    ->withErrors($e->errors());
            }

            Notification::make()
                ->success()
                ->title(__('client.invite_accepted_portal_notice'))
                ->send();

            return redirect()->to($clientPanel->getUrl());
        }

        // Prevent hijacking an existing logged-in staff/different buyer session on new buyer activation.
        if ($request->user() !== null) {
            return redirect()
                ->route('client.invite.show', ['token' => $token, 'lang' => $locale])
                ->withErrors(['token' => __('client.invite_sign_out_first')]);
        }

        $data = [
            'name' => $request->input('name'),
            'locale' => $request->input('locale', $locale),
            'company_name' => $request->input('company_name'),
            'job_title' => $request->input('job_title'),
            'phone' => $request->input('phone'),
            'password' => $request->input('password'),
            'password_confirmation' => $request->input('password_confirmation'),
        ];

        $user = $service->acceptNewBuyer($token, $data);

        Auth::login($user);
        $request->session()->regenerate();

        Notification::make()
            ->success()
            ->title(__('client.invite_welcome_notice'))
            ->send();

        return redirect()->to($clientPanel->getUrl());
    }

    public function switchAccount(Request $request, string $token): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $lang = $request->query('lang');

        return redirect()->route('client.invite.show', array_filter([
            'token' => $token,
            'lang' => is_string($lang) && Locales::supports($lang) ? $lang : null,
        ]));
    }

    private function resolveLocale(Request $request, ?string $invitationLocale): string
    {
        $queryLang = $request->query('lang');
        if (is_string($queryLang) && Locales::supports($queryLang)) {
            return $queryLang;
        }
        if (is_string($invitationLocale) && Locales::supports($invitationLocale)) {
            return $invitationLocale;
        }

        return Locales::default();
    }
}
