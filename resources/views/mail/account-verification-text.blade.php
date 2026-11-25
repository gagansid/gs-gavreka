{{ $brand }} — {{ __('security.mail_verify_heading', [], $mailLocale) }}

{{ __('security.mail_verify_greeting', ['name' => $user->name], $mailLocale) }},

{{ __('security.mail_verify_intro', ['brand' => $brand], $mailLocale) }}

{{ __('security.mail_verify_code_label', [], $mailLocale) }}: {{ $code }}
{{ __('security.mail_verify_expiry', ['minutes' => $ttlMinutes], $mailLocale) }}

{{ __('security.mail_verify_cta', [], $mailLocale) }}:
{{ $verifyUrl }}

{{ __('security.mail_meta_account', [], $mailLocale) }}: {{ $user->email }}
{{ __('security.mail_meta_time', [], $mailLocale) }}: {{ $requestedAt }} ({{ $timezone }})
{{ __('security.mail_meta_validity', [], $mailLocale) }}: {{ __('security.mail_meta_validity_value', ['minutes' => $ttlMinutes], $mailLocale) }}

{{ __('security.mail_security_warning_title', [], $mailLocale) }}:
{{ __('security.mail_security_warning_body', ['brand' => $brand], $mailLocale) }}

—
{{ $brand }} ({{ $siteUrl }})
