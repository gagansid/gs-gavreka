<!DOCTYPE html>
<html lang="{{ $locale }}" class="fi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ __('client.invite_page_title') }} — {{ \App\Support\Brand::name() }}</title>
    <link rel="icon" href="{{ $faviconUrl }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=plus-jakarta-sans:400,500,600,700,800&display=swap" rel="stylesheet">
    @vite(['resources/css/filament/admin/theme.css', 'resources/js/admin.js'])
    @include('filament.theme-variables')
</head>
<body class="fi-body">
    <main class="cashier-auth fi-auth-shell gv-invite-shell">
        <div class="cashier-auth-inner">
            <section class="cashier-auth-brand">
                @if(\App\Support\Brand::logoPath())
                    <img src="{{ asset('storage/'.\App\Support\Brand::logoPath()) }}" alt="{{ \App\Support\Brand::name() }}" class="gavreka-auth-logo">
                @elseif(\App\Support\Brand::isDefaultIdentity())
                    <img src="{{ asset('brand/logo-white.svg') }}" alt="{{ \App\Support\Brand::name() }}" class="gavreka-auth-logo">
                @endif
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
                        <span class="gv-invite-eyebrow">
                            <x-filament::icon icon="heroicon-o-shield-check" class="fi-icon" />
                            {{ __('client.portal_name') }}
                        </span>
                        <nav class="gv-invite-lang" aria-label="{{ __('admin.language') }}">
                            @foreach ($locales as $code => $label)
                                <a
                                    href="{{ route('client.invite.show', ['token' => $token, 'lang' => $code]) }}"
                                    class="{{ $locale === $code ? 'is-active' : '' }}"
                                    @if ($locale === $code) aria-current="page" @endif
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

                        <a href="{{ $loginUrl }}" class="fi-btn fi-color-gray fi-outlined gv-invite-btn gv-invite-btn-secondary">
                            <x-filament::icon icon="heroicon-o-arrow-right-end-on-rectangle" class="fi-icon" />
                            <span>{{ __('client.invite_go_to_login') }}</span>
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
                            <div class="gv-invite-alert" role="alert">
                                <x-filament::icon icon="heroicon-o-exclamation-circle" class="fi-icon" />
                                <span>{{ $errors->first() }}</span>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('client.invite.switch', ['token' => $token, 'lang' => $locale]) }}" novalidate class="gv-invite-form" data-invite-form>
                            @csrf
                            <button type="submit" class="fi-btn fi-color-primary gv-invite-btn gv-invite-btn-primary">
                                <x-filament::icon icon="heroicon-o-arrow-right-start-on-rectangle" class="fi-icon" />
                                <span>{{ __('client.invite_sign_out_continue') }}</span>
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
                            <div class="gv-invite-alert" role="alert">
                                <x-filament::icon icon="heroicon-o-exclamation-circle" class="fi-icon" />
                                <span>{{ $errors->first() }}</span>
                            </div>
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
                            <form method="POST" action="{{ route('client.invite.accept', ['token' => $token, 'lang' => $locale]) }}" novalidate class="gv-invite-form" data-invite-form>
                                @csrf
                                <button type="submit" class="fi-btn fi-color-primary gv-invite-btn gv-invite-btn-primary">
                                    <x-filament::icon icon="heroicon-o-check-circle" class="fi-icon" />
                                    <span>{{ __('client.invite_existing_accept_btn') }}</span>
                                </button>
                            </form>
                        @else
                            <div class="gv-invite-info" style="margin-bottom: 16px;">
                                {{ __('client.invite_existing_login_prompt') }}
                            </div>
                            <a href="{{ $loginUrl }}" class="fi-btn fi-color-primary gv-invite-btn gv-invite-btn-primary">
                                <x-filament::icon icon="heroicon-o-arrow-right-end-on-rectangle" class="fi-icon" />
                                <span>{{ __('client.invite_existing_login_btn') }}</span>
                            </a>
                        @endif
                    @else
                        <div class="fi-simple-header">
                            <h1 class="fi-simple-header-heading">{{ __('client.invite_new_heading') }}</h1>
                            <p class="fi-simple-header-subheading">{{ __('client.invite_new_subheading') }}</p>
                        </div>

                        @if ($errors->has('token') || $errors->has('email'))
                            <div class="gv-invite-alert" role="alert">
                                <x-filament::icon icon="heroicon-o-exclamation-circle" class="fi-icon" />
                                <span>{{ $errors->first('token') ?: $errors->first('email') }}</span>
                            </div>
                        @endif

                        <form method="POST" action="{{ route('client.invite.accept', ['token' => $token, 'lang' => $locale]) }}" novalidate class="gv-invite-form" data-invite-form>
                            @csrf
                            <input type="hidden" name="locale" value="{{ $locale }}">

                            <div class="gv-invite-field">
                                <label class="gv-invite-label" for="invite-email">{{ __('admin.email_address') }}</label>
                                <div class="fi-input-wrp fi-disabled">
                                    <div class="fi-input-wrp-prefix fi-input-wrp-prefix-has-content">
                                        <x-filament::icon icon="heroicon-o-envelope" class="fi-icon" />
                                    </div>
                                    <div class="fi-input-wrp-content-ctn">
                                        <input id="invite-email" type="email" value="{{ $invitation->email }}" readonly tabindex="-1" class="fi-input">
                                    </div>
                                    <span class="gv-invite-verified-pill">
                                        <x-filament::icon icon="heroicon-o-check-badge" class="fi-icon" />
                                        {{ __('client.invite_email_verified_badge') }}
                                    </span>
                                </div>
                            </div>

                            <div class="gv-invite-field">
                                <label class="gv-invite-label" for="invite-name">{{ __('client.buyer_name') }}</label>
                                <div class="fi-input-wrp {{ $errors->has('name') ? 'fi-invalid' : '' }}">
                                    <div class="fi-input-wrp-prefix fi-input-wrp-prefix-has-content">
                                        <x-filament::icon icon="heroicon-o-user" class="fi-icon" />
                                    </div>
                                    <div class="fi-input-wrp-content-ctn">
                                        <input
                                            id="invite-name"
                                            name="name"
                                            type="text"
                                            value="{{ old('name', $invitation->buyer_name) }}"
                                            autocomplete="name"
                                            maxlength="150"
                                            class="fi-input"
                                            @if ($errors->has('name')) aria-invalid="true" @endif
                                        >
                                    </div>
                                </div>
                                @error('name')
                                    <span class="gv-invite-error" role="alert">
                                        <x-filament::icon icon="heroicon-o-exclamation-circle" class="fi-icon" />
                                        <span>{{ $message }}</span>
                                    </span>
                                @enderror
                            </div>

                            <div class="gv-invite-field">
                                <label class="gv-invite-label" for="invite-company">
                                    <span>{{ __('client.company_name') }}</span>
                                    <span class="gv-invite-label-optional">({{ __('client.optional_placeholder') }})</span>
                                </label>
                                <div class="fi-input-wrp {{ $errors->has('company_name') ? 'fi-invalid' : '' }}">
                                    <div class="fi-input-wrp-prefix fi-input-wrp-prefix-has-content">
                                        <x-filament::icon icon="heroicon-o-building-office-2" class="fi-icon" />
                                    </div>
                                    <div class="fi-input-wrp-content-ctn">
                                        <input
                                            id="invite-company"
                                            name="company_name"
                                            type="text"
                                            value="{{ old('company_name', $invitation->company_name) }}"
                                            autocomplete="organization"
                                            maxlength="180"
                                            placeholder="{{ __('client.optional_placeholder') }}"
                                            class="fi-input"
                                            @if ($errors->has('company_name')) aria-invalid="true" @endif
                                        >
                                    </div>
                                </div>
                                @error('company_name')
                                    <span class="gv-invite-error" role="alert">
                                        <x-filament::icon icon="heroicon-o-exclamation-circle" class="fi-icon" />
                                        <span>{{ $message }}</span>
                                    </span>
                                @enderror
                            </div>

                            <div class="gv-invite-divider" aria-hidden="true">
                                <span>{{ __('client.invite_section_security') }}</span>
                            </div>

                            <div class="gv-invite-field">
                                <label class="gv-invite-label" for="invite-password">{{ __('fields.new_password') }}</label>
                                <div class="fi-input-wrp {{ $errors->has('password') ? 'fi-invalid' : '' }}">
                                    <div class="fi-input-wrp-prefix fi-input-wrp-prefix-has-content">
                                        <x-filament::icon icon="heroicon-o-lock-closed" class="fi-icon" />
                                    </div>
                                    <div class="fi-input-wrp-content-ctn">
                                        <input
                                            id="invite-password"
                                            name="password"
                                            type="password"
                                            autocomplete="new-password"
                                            placeholder="{{ __('ui.password_new_placeholder') }}"
                                            class="fi-input"
                                            aria-describedby="invite-password-rules"
                                            data-password-input
                                            @if ($errors->has('password')) aria-invalid="true" @endif
                                        >
                                    </div>
                                    <div class="fi-input-wrp-actions">
                                        <button
                                            type="button"
                                            class="fi-icon-btn gv-invite-eye-btn"
                                            data-toggle-password="invite-password"
                                            aria-pressed="false"
                                            aria-label="{{ __('client.toggle_password_show') }}"
                                            data-label-show="{{ __('client.toggle_password_show') }}"
                                            data-label-hide="{{ __('client.toggle_password_hide') }}"
                                        >
                                            <span data-eye-icon="show"><x-filament::icon icon="heroicon-o-eye" class="fi-icon" /></span>
                                            <span data-eye-icon="hide"><x-filament::icon icon="heroicon-o-eye-slash" class="fi-icon" /></span>
                                        </button>
                                    </div>
                                </div>
                                <div id="invite-password-rules" class="gv-invite-pw-rules" aria-label="{{ __('client.password_strong_help') }}">
                                    <span class="gv-invite-pw-rule" data-pw-rule="length">
                                        <x-filament::icon icon="heroicon-o-check-circle" class="fi-icon" />
                                        {{ __('client.password_rule_length') }}
                                    </span>
                                    <span class="gv-invite-pw-rule" data-pw-rule="letters">
                                        <x-filament::icon icon="heroicon-o-check-circle" class="fi-icon" />
                                        {{ __('client.password_rule_letters') }}
                                    </span>
                                    <span class="gv-invite-pw-rule" data-pw-rule="numbers">
                                        <x-filament::icon icon="heroicon-o-check-circle" class="fi-icon" />
                                        {{ __('client.password_rule_numbers') }}
                                    </span>
                                </div>
                                @error('password')
                                    <span class="gv-invite-error" role="alert">
                                        <x-filament::icon icon="heroicon-o-exclamation-circle" class="fi-icon" />
                                        <span>{{ $message }}</span>
                                    </span>
                                @enderror
                            </div>

                            <div class="gv-invite-field">
                                <label class="gv-invite-label" for="invite-password-confirm">{{ __('fields.confirm_password') }}</label>
                                <div class="fi-input-wrp">
                                    <div class="fi-input-wrp-prefix fi-input-wrp-prefix-has-content">
                                        <x-filament::icon icon="heroicon-o-lock-closed" class="fi-icon" />
                                    </div>
                                    <div class="fi-input-wrp-content-ctn">
                                        <input
                                            id="invite-password-confirm"
                                            name="password_confirmation"
                                            type="password"
                                            autocomplete="new-password"
                                            placeholder="{{ __('ui.password_confirm_placeholder') }}"
                                            class="fi-input"
                                        >
                                    </div>
                                    <div class="fi-input-wrp-actions">
                                        <button
                                            type="button"
                                            class="fi-icon-btn gv-invite-eye-btn"
                                            data-toggle-password="invite-password-confirm"
                                            aria-pressed="false"
                                            aria-label="{{ __('client.toggle_password_show') }}"
                                            data-label-show="{{ __('client.toggle_password_show') }}"
                                            data-label-hide="{{ __('client.toggle_password_hide') }}"
                                        >
                                            <span data-eye-icon="show"><x-filament::icon icon="heroicon-o-eye" class="fi-icon" /></span>
                                            <span data-eye-icon="hide"><x-filament::icon icon="heroicon-o-eye-slash" class="fi-icon" /></span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <button type="submit" class="fi-btn fi-color-primary gv-invite-btn gv-invite-btn-primary" style="margin-top: 4px;">
                                <x-filament::icon icon="heroicon-o-check-circle" class="fi-icon" />
                                <span>{{ __('client.invite_new_submit_btn') }}</span>
                            </button>
                        </form>
                    @endif
                </div>
                <p class="cashier-auth-version">{{ \App\Support\Brand::name() }} · {{ __('client.portal_name') }} · {{ \App\Support\Brand::version() }}</p>
            </div>
        </div>
    </main>

    <script>
        (() => {
            document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
                btn.addEventListener('click', () => {
                    const input = document.getElementById(btn.getAttribute('data-toggle-password') || '');
                    if (!input) return;
                    const showing = input.type === 'text';
                    input.type = showing ? 'password' : 'text';
                    btn.setAttribute('aria-pressed', showing ? 'false' : 'true');
                    btn.setAttribute('aria-label', showing ? (btn.dataset.labelShow || '') : (btn.dataset.labelHide || ''));
                });
            });

            const pwInput = document.querySelector('[data-password-input]');
            if (pwInput) {
                const rules = {
                    length: document.querySelector('[data-pw-rule="length"]'),
                    letters: document.querySelector('[data-pw-rule="letters"]'),
                    numbers: document.querySelector('[data-pw-rule="numbers"]'),
                };
                const syncRules = () => {
                    const value = pwInput.value || '';
                    rules.length?.classList.toggle('is-met', value.length >= 12);
                    rules.letters?.classList.toggle('is-met', /\p{L}/u.test(value));
                    rules.numbers?.classList.toggle('is-met', /\p{N}/u.test(value));
                };
                pwInput.addEventListener('input', syncRules);
                syncRules();
            }

            document.querySelectorAll('[data-invite-form]').forEach((form) => {
                form.addEventListener('submit', () => {
                    const submit = form.querySelector('button[type="submit"]');
                    if (submit && !submit.disabled) {
                        submit.disabled = true;
                    }
                });
            });
        })();
    </script>
</body>
</html>
