@php
    $isExisting = $invitation->is_existing_buyer;
    $subjectKey = $isExisting ? 'client.mail_invite_existing_subject' : 'client.mail_invite_new_subject';
    $headingKey = $isExisting ? 'client.mail_invite_existing_heading' : 'client.mail_invite_new_heading';
    $introKey = $isExisting ? 'client.mail_invite_existing_intro' : 'client.mail_invite_new_intro';
    $ctaKey = $isExisting ? 'client.mail_invite_existing_cta' : 'client.mail_invite_new_cta';
@endphp
@extends('mail.layout', [
    'mailLocale' => $mailLocale,
    'brand' => $brand,
    'siteUrl' => $siteUrl,
    'contactEmail' => $contactEmail,
    'emailTitle' => __($subjectKey, ['brand' => $brand], $mailLocale),
    'preheader' => __('client.mail_invite_preheader', ['brand' => $brand], $mailLocale),
    'categoryLabel' => __('client.mail_category_portal', [], $mailLocale),
])

@section('content')
    <h1 style="margin:0 0 12px;font-size:22px;font-weight:700;line-height:30px;letter-spacing:-0.3px;color:#0f172a;">
        {{ __($headingKey, ['brand' => $brand], $mailLocale) }}
    </h1>

    <p style="margin:0 0 10px;font-size:14.5px;line-height:23px;color:#1e293b;font-weight:600;">
        {{ __('client.mail_invite_greeting', ['name' => $invitation->buyer_name], $mailLocale) }},
    </p>

    <p style="margin:0 0 24px;font-size:14.5px;line-height:23px;color:#475569;">
        {{ __($introKey, ['brand' => $brand, 'inviter' => $inviterName], $mailLocale) }}
    </p>

    {{-- Primary CTA Button --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 26px;">
        <tr>
            <td align="center">
                <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                    <tr>
                        <td align="center" style="border-radius:8px;background-color:#2d4282;">
                            <a href="{{ $inviteUrl }}" target="_blank" rel="noopener" style="display:inline-block;padding:13px 28px;font-size:14px;font-weight:600;line-height:20px;color:#ffffff;text-decoration:none;border-radius:8px;background-color:#2d4282;">
                                {{ __($ctaKey, [], $mailLocale) }}
                            </a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- Invitation Metadata Table --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;border:1px solid #e2e8f0;border-radius:8px;border-collapse:separate;overflow:hidden;">
        <tr>
            <td style="padding:10px 16px;font-size:12.5px;color:#64748b;background-color:#f8fafc;border-bottom:1px solid #eef2f7;width:38%;">
                {{ __('client.mail_meta_email', [], $mailLocale) }}
            </td>
            <td style="padding:10px 16px;font-size:13px;font-weight:600;color:#0f172a;background-color:#ffffff;border-bottom:1px solid #eef2f7;word-break:break-all;">
                {{ $invitation->email }}
            </td>
        </tr>
        @if (filled($invitation->company_name))
            <tr>
                <td style="padding:10px 16px;font-size:12.5px;color:#64748b;background-color:#f8fafc;border-bottom:1px solid #eef2f7;">
                    {{ __('client.company_name', [], $mailLocale) }}
                </td>
                <td style="padding:10px 16px;font-size:13px;font-weight:500;color:#1e293b;background-color:#ffffff;border-bottom:1px solid #eef2f7;">
                    {{ $invitation->company_name }}
                </td>
            </tr>
        @endif
        <tr>
            <td style="padding:10px 16px;font-size:12.5px;color:#64748b;background-color:#f8fafc;border-bottom:1px solid #eef2f7;">
                {{ __('client.invited_by', [], $mailLocale) }}
            </td>
            <td style="padding:10px 16px;font-size:13px;font-weight:500;color:#1e293b;background-color:#ffffff;border-bottom:1px solid #eef2f7;">
                {{ $inviterName }}
            </td>
        </tr>
        <tr>
            <td style="padding:10px 16px;font-size:12.5px;color:#64748b;background-color:#f8fafc;">
                {{ __('client.expires_at', [], $mailLocale) }}
            </td>
            <td style="padding:10px 16px;font-size:13px;font-weight:500;color:#1e293b;background-color:#ffffff;">
                {{ $expiresFormatted }} ({{ $timezone }})
            </td>
        </tr>
    </table>

    {{-- Security Advisory Callout --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;background-color:#fffbeb;border:1px solid #fde68a;border-left:4px solid #d97706;border-radius:6px;">
        <tr>
            <td style="padding:13px 16px;">
                <div style="font-size:12.5px;font-weight:700;color:#92400e;margin-bottom:4px;">
                    {{ __('client.mail_security_title', [], $mailLocale) }}
                </div>
                <div style="font-size:12.5px;line-height:19px;color:#78350f;">
                    {{ __('client.mail_security_body', ['brand' => $brand], $mailLocale) }}
                </div>
            </td>
        </tr>
    </table>

    {{-- Fallback Plain URL --}}
    <div style="padding-top:16px;border-top:1px solid #eef2f7;font-size:12px;line-height:19px;color:#64748b;">
        <p style="margin:0 0 6px;">{{ __('security.mail_fallback_link', [], $mailLocale) }}</p>
        <p style="margin:0;word-break:break-all;font-family:'SFMono-Regular',ui-monospace,Menlo,Monaco,Consolas,monospace;font-size:11.5px;color:#2d4282;">
            <a href="{{ $inviteUrl }}" style="color:#2d4282;text-decoration:underline;">{{ $inviteUrl }}</a>
        </p>
    </div>
@endsection
