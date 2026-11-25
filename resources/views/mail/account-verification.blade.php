@extends('mail.layout', [
    'mailLocale' => $mailLocale,
    'brand' => $brand,
    'siteUrl' => $siteUrl,
    'contactEmail' => $contactEmail,
    'emailTitle' => __('security.mail_verify_subject', ['brand' => $brand], $mailLocale),
    'preheader' => __('security.mail_verify_preheader', ['minutes' => $ttlMinutes], $mailLocale),
    'categoryLabel' => __('security.mail_category_security', [], $mailLocale),
])

@section('content')
    <h1 style="margin:0 0 12px;font-size:22px;font-weight:700;line-height:30px;letter-spacing:-0.3px;color:#0f172a;">
        {{ __('security.mail_verify_heading', [], $mailLocale) }}
    </h1>

    <p style="margin:0 0 10px;font-size:14.5px;line-height:23px;color:#1e293b;font-weight:600;">
        {{ __('security.mail_verify_greeting', ['name' => $user->name], $mailLocale) }},
    </p>

    <p style="margin:0 0 24px;font-size:14.5px;line-height:23px;color:#475569;">
        {{ __('security.mail_verify_intro', ['brand' => $brand], $mailLocale) }}
    </p>

    {{-- 6-digit OTP Panel --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 24px;background-color:#f8fafc;border:1px solid #dbe4f0;border-radius:10px;">
        <tr>
            <td align="center" style="padding:24px 20px;">
                <div style="font-size:11px;font-weight:700;letter-spacing:1px;text-transform:uppercase;color:#64748b;margin-bottom:10px;">
                    {{ __('security.mail_verify_code_label', [], $mailLocale) }}
                </div>
                <div class="gv-mail-code" style="font-family:'SFMono-Regular',ui-monospace,Menlo,Monaco,Consolas,'Liberation Mono',monospace;font-size:34px;font-weight:800;letter-spacing:10px;padding-left:10px;line-height:42px;color:#1b2a55;">
                    {{ $code }}
                </div>
                <div style="margin-top:10px;font-size:12.5px;line-height:18px;color:#64748b;">
                    {{ __('security.mail_verify_expiry', ['minutes' => $ttlMinutes], $mailLocale) }}
                </div>
            </td>
        </tr>
    </table>

    {{-- Primary CTA Button --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 26px;">
        <tr>
            <td align="center">
                <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                    <tr>
                        <td align="center" style="border-radius:8px;background-color:#2d4282;">
                            <a href="{{ $verifyUrl }}" target="_blank" rel="noopener" style="display:inline-block;padding:13px 28px;font-size:14px;font-weight:600;line-height:20px;color:#ffffff;text-decoration:none;border-radius:8px;background-color:#2d4282;">
                                {{ __('security.mail_verify_cta', [], $mailLocale) }}
                            </a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- Verification Metadata Table --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;border:1px solid #e2e8f0;border-radius:8px;border-collapse:separate;overflow:hidden;">
        <tr>
            <td style="padding:10px 16px;font-size:12.5px;color:#64748b;background-color:#f8fafc;border-bottom:1px solid #eef2f7;width:38%;">
                {{ __('security.mail_meta_account', [], $mailLocale) }}
            </td>
            <td style="padding:10px 16px;font-size:13px;font-weight:600;color:#0f172a;background-color:#ffffff;border-bottom:1px solid #eef2f7;word-break:break-all;">
                {{ $user->email }}
            </td>
        </tr>
        <tr>
            <td style="padding:10px 16px;font-size:12.5px;color:#64748b;background-color:#f8fafc;border-bottom:1px solid #eef2f7;">
                {{ __('security.mail_meta_time', [], $mailLocale) }}
            </td>
            <td style="padding:10px 16px;font-size:13px;font-weight:500;color:#1e293b;background-color:#ffffff;border-bottom:1px solid #eef2f7;">
                {{ $requestedAt }} ({{ $timezone }})
            </td>
        </tr>
        <tr>
            <td style="padding:10px 16px;font-size:12.5px;color:#64748b;background-color:#f8fafc;">
                {{ __('security.mail_meta_validity', [], $mailLocale) }}
            </td>
            <td style="padding:10px 16px;font-size:13px;font-weight:500;color:#1e293b;background-color:#ffffff;">
                {{ __('security.mail_meta_validity_value', ['minutes' => $ttlMinutes], $mailLocale) }}
            </td>
        </tr>
    </table>

    {{-- Security Advisory Callout --}}
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 22px;background-color:#fffbeb;border:1px solid #fde68a;border-left:4px solid #d97706;border-radius:6px;">
        <tr>
            <td style="padding:13px 16px;">
                <div style="font-size:12.5px;font-weight:700;color:#92400e;margin-bottom:4px;">
                    {{ __('security.mail_security_warning_title', [], $mailLocale) }}
                </div>
                <div style="font-size:12.5px;line-height:19px;color:#78350f;">
                    {{ __('security.mail_security_warning_body', ['brand' => $brand], $mailLocale) }}
                </div>
            </td>
        </tr>
    </table>

    {{-- Fallback Plain URL --}}
    <div style="padding-top:16px;border-top:1px solid #eef2f7;font-size:12px;line-height:19px;color:#64748b;">
        <p style="margin:0 0 6px;">{{ __('security.mail_fallback_link', [], $mailLocale) }}</p>
        <p style="margin:0;word-break:break-all;font-family:'SFMono-Regular',ui-monospace,Menlo,Monaco,Consolas,monospace;font-size:11.5px;color:#2d4282;">
            <a href="{{ $verifyUrl }}" style="color:#2d4282;text-decoration:underline;">{{ $verifyUrl }}</a>
        </p>
    </div>
@endsection
