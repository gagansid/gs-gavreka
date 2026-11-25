@php
    $isExisting = $invitation->is_existing_buyer;
    $headingKey = $isExisting ? 'client.mail_invite_existing_heading' : 'client.mail_invite_new_heading';
    $introKey = $isExisting ? 'client.mail_invite_existing_intro' : 'client.mail_invite_new_intro';
    $ctaKey = $isExisting ? 'client.mail_invite_existing_cta' : 'client.mail_invite_new_cta';
@endphp
{{ $brand }} — {{ __($headingKey, ['brand' => $brand], $mailLocale) }}

{{ __('client.mail_invite_greeting', ['name' => $invitation->buyer_name], $mailLocale) }},

{{ __($introKey, ['brand' => $brand, 'inviter' => $inviterName], $mailLocale) }}

{{ __($ctaKey, [], $mailLocale) }}:
{{ $inviteUrl }}

{{ __('client.mail_meta_email', [], $mailLocale) }}: {{ $invitation->email }}
@if (filled($invitation->company_name))
{{ __('client.company_name', [], $mailLocale) }}: {{ $invitation->company_name }}
@endif
{{ __('client.invited_by', [], $mailLocale) }}: {{ $inviterName }}
{{ __('client.expires_at', [], $mailLocale) }}: {{ $expiresFormatted }} ({{ $timezone }})

{{ __('client.mail_security_title', [], $mailLocale) }}:
{{ __('client.mail_security_body', ['brand' => $brand], $mailLocale) }}

—
{{ $brand }} ({{ $siteUrl }})
