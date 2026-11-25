<!DOCTYPE html>
<html lang="{{ $locale }}" class="fi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('client.invite_page_title') }} — Gavreka</title>
    <link rel="icon" href="{{ $faviconUrl }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800&display=swap" rel="stylesheet">
    @vite(['resources/css/filament/admin/theme.css', 'resources/js/admin.js'])
    @include('filament.theme-variables')
    <style>
        .gv-invite-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 18px;
        }
        .gv-invite-lang {
            display: inline-flex;
            gap: 4px;
            margin-inline-start: auto;
            padding: 2px;
            border: 1px solid var(--site-border);
            border-radius: 6px;
            background: #f8f9fb;
        }
        .gv-invite-lang a {
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11.5px;
            font-weight: 600;
            color: var(--site-muted);
            text-decoration: none;
        }
        .gv-invite-lang a.is-active {
            background: var(--site-primary);
            color: #ffffff;
        }
        .gv-invite-form {
            display: grid;
            gap: 14px;
        }
        .gv-invite-field {
            display: grid;
            gap: 6px;
        }
        .gv-invite-label {
            font-size: 13px;
            font-weight: 500;
            color: var(--site-text);
        }
        .gv-invite-input {
            width: 100%;
            min-height: var(--control-h);
            padding: 0 12px;
            border: 0;
            border-radius: var(--control-radius);
            background-color: #f8f9fb;
            box-shadow: inset 0 0 0 1px #e1e4ea;
            font-size: var(--control-font);
            color: var(--site-text);
            outline: none;
        }
        .gv-invite-input:focus {
            background-color: #ffffff;
            box-shadow: inset 0 0 0 1px var(--site-primary), 0 0 0 4px rgb(45 66 130 / 0.12);
        }
        .gv-invite-input[readonly] {
            background-color: #f1f4f9;
            color: var(--site-muted);
            cursor: not-allowed;
        }
        .gv-invite-input.is-invalid {
            box-shadow: inset 0 0 0 1px #d63939;
        }
        .gv-invite-help {
            font-size: 12px;
            color: var(--site-muted);
            line-height: 1.45;
        }
        .gv-invite-error {
            font-size: 12px;
            color: #d12f2f;
            line-height: 1.45;
        }
        .gv-invite-alert {
            padding: 12px 14px;
            border-radius: 8px;
            border: 1px solid #fecaca;
            background: #fef2f2;
            color: #991b1b;
            font-size: 13px;
            line-height: 1.5;
            margin-bottom: 14px;
        }
        .gv-invite-info {
            padding: 12px 14px;
            border-radius: 8px;
            border: 1px solid #dbe4f0;
            background: #f8fafc;
            color: #334155;
            font-size: 13px;
            line-height: 1.55;
        }
        .gv-invite-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            min-height: var(--control-h);
            padding: 0 16px;
            border: 1px solid transparent;
            border-radius: var(--control-radius);
            background-color: var(--primary-btn, #2d4282);
            color: #ffffff;
            font-size: var(--control-font);
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
        }
        .gv-invite-btn:hover {
            background-color: var(--primary-btn-hover, #25386f);
        }
        .gv-invite-btn-secondary {
            background-color: #ffffff;
            border-color: #d6dae2;
            color: var(--site-text);
        }
        .gv-invite-btn-secondary:hover {
            background-color: #f8f9fb;
        }
        .gv-invite-row {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }
        @media (max-width: 480px) {
            .gv-invite-row {
                grid-template-columns: 1fr;
            }
        }
        .gv-invite-state-icon {
            display: grid;
            place-items: center;
            width: 44px;
            height: 44px;
            border-radius: 10px;
            margin-bottom: 14px;
            background: rgb(45 66 130 / 0.08);
            color: var(--site-primary);
        }
        .gv-invite-state-icon.is-danger {
            background: rgb(214 57 57 / 0.1);
            color: #d12f2f;
        }
        .gv-invite-state-icon svg {
            width: 22px;
            height: 22px;
        }
        .gv-invite-meta {
            display: grid;
            gap: 6px;
            padding: 12px 14px;
            border: 1px solid var(--site-border);
            border-radius: 8px;
            background: #f8f9fb;
            font-size: 13px;
        }
        .gv-invite-meta div {
            display: flex;
            justify-content: space-between;
            gap: 12px;
        }
        .gv-invite-meta dt {
            color: var(--site-muted);
        }
        .gv-invite-meta dd {
            color: var(--site-text);
            font-weight: 600;
            text-align: right;
            word-break: break-word;
        }
    </style>
</head>
<body class="fi-body">
    <main class="cashier-auth fi-auth-shell">
        <div class="cashier-auth-inner">
            <section class="cashier-auth-brand">
                <img src="{{ asset('brand/logo-white.svg') }}" alt="Gavreka" class="gavreka-auth-logo">
                <h2>{{ __('client.portal_login_heading') }}</h2>
                <p>{{ __('client.portal_login_description') }}</p>
                <ul>
                    @foreach (['heroicon-o-clipboard-document-check' => 'portal_login_progress', 'heroicon-o-credit-card' => 'portal_login_billing', 'heroicon-o-shield-check' => 'portal_login_security'] as $icon => $label)
                        <li>{{ \Filament\Support\generate_icon_html($icon, attributes: new \Illuminate\View\ComponentAttributeBag(['class' => 'site-icon'])) }} {{ __('client.'.$label) }}</li>
                    @endforeach
                </ul>
            </section>

            <div class="cashier-auth-column">
                <div class="cashier-auth-card">
                    <div class="gv-invite-top">
                        <div class="cashier-auth-logo" style="margin-bottom: 0;">
                            @include('filament.brand-logo')
                        </div>
                        <nav class="gv-invite-lang" aria-label="{{ __('admin.language') }}">
                            @foreach ($locales as $code => $label)
                                <a
                                    href="{{ route('client.invite.show', ['token' => $token, 'lang' => $code]) }}"
                                    class="{{ $locale === $code ? 'is-active' : '' }}"
                                >{{ strtoupper($code) }}</a>
                            @endforeach
                        </nav>
                    </div>

                    @if ($state !== 'valid')
                        <div class="gv-invite-state-icon is-danger">
                            <x-filament::icon icon="heroicon-o-exclamation-triangle" />
                        </div>
                        <div class="fi-simple-header" style="margin-bottom: 14px;">
                            <h1 class="fi-simple-header-heading">{{ __('client.invite_invalid_heading_'.$reason) }}</h1>
                            <p class="fi-simple-header-subheading">{{ __('client.invite_invalid_body_'.$reason) }}</p>
                        </div>

                        <div class="gv-invite-info" style="margin-bottom: 16px;">
                            {{ __('client.invite_contact_team_help') }}
                            @if ($contactEmail)
                                <br><strong><a href="mailto:{{ $contactEmail }}" style="color: var(--site-primary);">{{ $contactEmail }}</a></strong>
                            @endif
                        </div>

                        <a href="{{ $loginUrl }}" class="gv-invite-btn gv-invite-btn-secondary">
                            {{ __('client.invite_go_to_login') }}
                        </a>
                    @elseif ($staffLoggedIn || $accountMismatch)
                        <div class="gv-invite-state-icon is-danger">
                            <x-filament::icon icon="heroicon-o-shield-exclamation" />
                        </div>
                        <div class="fi-simple-header" style="margin-bottom: 14px;">
                            <h1 class="fi-simple-header-heading">{{ __('client.invite_switch_account_heading') }}</h1>
                            <p class="fi-simple-header-subheading">
                                {{ $staffLoggedIn
                                    ? __('client.invite_staff_session_warning', ['current' => $authUser->email, 'target' => $invitation->email])
                                    : __('client.invite_mismatch_session_warning', ['current' => $authUser->email, 'target' => $invitation->email]) }}
                            </p>
                        </div>

                        @if ($errors->any())
                            <div class="gv-invite-alert">{{ $errors->first() }}</div>
                        @endif

                        <form method="POST" action="{{ route('client.invite.switch', ['token' => $token, 'lang' => $locale]) }}" novalidate class="gv-invite-form">
                            @csrf
                            <button type="submit" class="gv-invite-btn">
                                {{ __('client.invite_sign_out_continue') }}
                            </button>
                        </form>
                    @elseif ($invitation->is_existing_buyer)
                        <div class="gv-invite-state-icon">
                            <x-filament::icon icon="heroicon-o-envelope-open" />
                        </div>
                        <div class="fi-simple-header" style="margin-bottom: 16px;">
                            <h1 class="fi-simple-header-heading">{{ __('client.invite_existing_heading') }}</h1>
                            <p class="fi-simple-header-subheading">{{ __('client.invite_existing_subheading') }}</p>
                        </div>

                        @if ($errors->any())
                            <div class="gv-invite-alert">{{ $errors->first() }}</div>
                        @endif

                        <dl class="gv-invite-meta" style="margin-bottom: 18px;">
                            <div>
                                <dt>{{ __('admin.email_address') }}</dt>
                                <dd>{{ $invitation->email }}</dd>
                            </div>
                            <div>
                                <dt>{{ __('client.buyer_name') }}</dt>
                                <dd>{{ $invitation->buyer_name }}</dd>
                            </div>
                            @if (filled($invitation->company_name))
                                <div>
                                    <dt>{{ __('client.company_name') }}</dt>
                                    <dd>{{ $invitation->company_name }}</dd>
                                </div>
                            @endif
                        </dl>

                        @if ($authUser)
                            <form method="POST" action="{{ route('client.invite.accept', ['token' => $token, 'lang' => $locale]) }}" novalidate class="gv-invite-form">
                                @csrf
                                <button type="submit" class="gv-invite-btn">
                                    {{ __('client.invite_existing_accept_btn') }}
                                </button>
                            </form>
                        @else
                            <div class="gv-invite-info" style="margin-bottom: 16px;">
                                {{ __('client.invite_existing_login_prompt') }}
                            </div>
                            <a href="{{ $loginUrl }}" class="gv-invite-btn">
                                {{ __('client.invite_existing_login_btn') }}
                            </a>
                        @endif
                    @else
                        <div class="fi-simple-header" style="margin-bottom: 18px;">
                            <h1 class="fi-simple-header-heading">{{ __('client.invite_new_heading') }}</h1>
                            <p class="fi-simple-header-subheading">{{ __('client.invite_new_subheading') }}</p>
                        </div>

                        @if ($errors->has('token') || $errors->has('email'))
                            <div class="gv-invite-alert">{{ $errors->first('token') ?: $errors->first('email') }}</div>
                        @endif

                        <form method="POST" action="{{ route('client.invite.accept', ['token' => $token, 'lang' => $locale]) }}" novalidate class="gv-invite-form">
                            @csrf

                            <div class="gv-invite-field">
                                <label class="gv-invite-label" for="invite-email">{{ __('admin.email_address') }}</label>
                                <input id="invite-email" type="email" value="{{ $invitation->email }}" readonly class="gv-invite-input">
                            </div>

                            <div class="gv-invite-field">
                                <label class="gv-invite-label" for="invite-name">{{ __('client.buyer_name') }}</label>
                                <input
                                    id="invite-name"
                                    name="name"
                                    type="text"
                                    value="{{ old('name', $invitation->buyer_name) }}"
                                    autocomplete="name"
                                    maxlength="150"
                                    class="gv-invite-input {{ $errors->has('name') ? 'is-invalid' : '' }}"
                                >
                                @error('name')
                                    <span class="gv-invite-error">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="gv-invite-row">
                                <div class="gv-invite-field">
                                    <label class="gv-invite-label" for="invite-company">{{ __('client.company_name') }}</label>
                                    <input
                                        id="invite-company"
                                        name="company_name"
                                        type="text"
                                        value="{{ old('company_name', $invitation->company_name) }}"
                                        autocomplete="organization"
                                        maxlength="180"
                                        placeholder="{{ __('client.optional_placeholder') }}"
                                        class="gv-invite-input {{ $errors->has('company_name') ? 'is-invalid' : '' }}"
                                    >
                                    @error('company_name')
                                        <span class="gv-invite-error">{{ $message }}</span>
                                    @enderror
                                </div>

                                <div class="gv-invite-field">
                                    <label class="gv-invite-label" for="invite-locale">{{ __('admin.language') }}</label>
                                    <select id="invite-locale" name="locale" class="gv-invite-input {{ $errors->has('locale') ? 'is-invalid' : '' }}">
                                        @foreach ($locales as $code => $label)
                                            <option value="{{ $code }}" @selected(old('locale', $locale) === $code)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                    @error('locale')
                                        <span class="gv-invite-error">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>

                            <div class="gv-invite-field">
                                <label class="gv-invite-label" for="invite-password">{{ __('fields.new_password') }}</label>
                                <input
                                    id="invite-password"
                                    name="password"
                                    type="password"
                                    autocomplete="new-password"
                                    placeholder="{{ __('ui.password_new_placeholder') }}"
                                    class="gv-invite-input {{ $errors->has('password') ? 'is-invalid' : '' }}"
                                >
                                <span class="gv-invite-help">{{ __('client.password_strong_help') }}</span>
                                @error('password')
                                    <span class="gv-invite-error">{{ $message }}</span>
                                @enderror
                            </div>

                            <div class="gv-invite-field">
                                <label class="gv-invite-label" for="invite-password-confirm">{{ __('fields.confirm_password') }}</label>
                                <input
                                    id="invite-password-confirm"
                                    name="password_confirmation"
                                    type="password"
                                    autocomplete="new-password"
                                    placeholder="{{ __('ui.password_confirm_placeholder') }}"
                                    class="gv-invite-input"
                                >
                            </div>

                            <button type="submit" class="gv-invite-btn" style="margin-top: 4px;">
                                {{ __('client.invite_new_submit_btn') }}
                            </button>
                        </form>
                    @endif
                </div>
                <p class="cashier-auth-version">Gavreka · {{ __('client.portal_name') }} · v1.0.0</p>
            </div>
        </div>
    </main>
</body>
</html>
