@extends('mail.layout', [
    'mailLocale' => $mailLocale,
    'brand' => $brand,
    'siteUrl' => $siteUrl,
    'contactEmail' => $contactEmail,
    'emailTitle' => __('security.mail_test_subject', ['brand' => $brand], $mailLocale),
    'preheader' => __('security.mail_test_preheader', ['brand' => $brand], $mailLocale),
    'categoryLabel' => __('security.mail_category_system', [], $mailLocale),
])

@section('content')
    <div style="margin:0 0 14px;">
        <span style="display:inline-block;padding:4px 11px;border-radius:999px;background-color:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:12px;font-weight:700;">
            &#10003;&nbsp;{{ __('security.mail_test_badge', [], $mailLocale) }}
        </span>
    </div>

    <h1 style="margin:0 0 12px;font-size:22px;font-weight:700;line-height:30px;letter-spacing:-0.3px;color:#0f172a;">
        {{ __('security.mail_test_heading', [], $mailLocale) }}
    </h1>

    <p style="margin:0 0 24px;font-size:14.5px;line-height:23px;color:#475569;">
        {{ __('security.mail_test_intro', ['brand' => $brand], $mailLocale) }}
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 6px;border:1px solid #e2e8f0;border-radius:8px;border-collapse:separate;overflow:hidden;">
        <tr>
            <td style="padding:10px 16px;font-size:12.5px;color:#64748b;background-color:#f8fafc;border-bottom:1px solid #eef2f7;width:36%;">
                {{ __('security.mail_test_meta_recipient', [], $mailLocale) }}
            </td>
            <td style="padding:10px 16px;font-size:13px;font-weight:600;color:#0f172a;background-color:#ffffff;border-bottom:1px solid #eef2f7;word-break:break-all;">
                {{ $recipient->email }}
            </td>
        </tr>
        <tr>
            <td style="padding:10px 16px;font-size:12.5px;color:#64748b;background-color:#f8fafc;border-bottom:1px solid #eef2f7;">
                {{ __('security.mail_test_meta_sender', [], $mailLocale) }}
            </td>
            <td style="padding:10px 16px;font-size:13px;font-weight:500;color:#1e293b;background-color:#ffffff;border-bottom:1px solid #eef2f7;word-break:break-all;">
                {{ $senderDisplay }}
            </td>
        </tr>
        <tr>
            <td style="padding:10px 16px;font-size:12.5px;color:#64748b;background-color:#f8fafc;border-bottom:1px solid #eef2f7;">
                {{ __('security.mail_test_meta_host', [], $mailLocale) }}
            </td>
            <td style="padding:10px 16px;font-size:13px;font-family:'SFMono-Regular',ui-monospace,Menlo,Monaco,Consolas,monospace;color:#1e293b;background-color:#ffffff;border-bottom:1px solid #eef2f7;">
                {{ $smtpSummary }}
            </td>
        </tr>
        <tr>
            <td style="padding:10px 16px;font-size:12.5px;color:#64748b;background-color:#f8fafc;">
                {{ __('security.mail_test_meta_time', [], $mailLocale) }}
            </td>
            <td style="padding:10px 16px;font-size:13px;font-weight:500;color:#1e293b;background-color:#ffffff;">
                {{ $sentAt }} ({{ $timezone }})
            </td>
        </tr>
    </table>
@endsection
