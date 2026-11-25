@php
    $mailLocale = app()->getLocale();
    $brand = \App\Support\Seo::siteName();
    $siteUrl = url('/');
    $contactEmail = $replyAddress ?: (app(\App\Services\SiteSettings::class)->get('contact_email') ?: null);
    $receivedAt = $contact->created_at->timezone(\App\Filament\Shared\ResourceTable::zone())->format(\App\Filament\Shared\ResourceTable::dateTimeFormat());
@endphp
@extends('mail.layout', [
    'mailLocale' => $mailLocale,
    'brand' => $brand,
    'siteUrl' => $siteUrl,
    'contactEmail' => $contactEmail,
    'emailTitle' => $replySubject,
    'preheader' => __('security.mail_reply_preheader', ['brand' => $brand], $mailLocale),
    'categoryLabel' => __('security.mail_category_reply', [], $mailLocale),
    'footerNote' => __('security.mail_reply_footer_note', ['brand' => $brand], $mailLocale),
])

@section('content')
    <p style="margin:0 0 14px;font-size:14.5px;line-height:23px;color:#0f172a;font-weight:600;">
        {{ __('security.mail_reply_greeting', ['name' => $contact->name], $mailLocale) }},
    </p>

    <div style="margin:0 0 26px;font-size:14.5px;line-height:24px;color:#334155;">
        {!! nl2br(e($replyBody)) !!}
    </div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0;background-color:#f8fafc;border:1px solid #e2e8f0;border-left:4px solid #94a3b8;border-radius:6px;">
        <tr>
            <td style="padding:14px 18px;">
                <div style="font-size:11.5px;font-weight:700;letter-spacing:0.4px;text-transform:uppercase;color:#64748b;margin-bottom:6px;">
                    {{ __('security.mail_reply_original_heading', [], $mailLocale) }}
                </div>
                <div style="font-size:12.5px;color:#64748b;margin-bottom:8px;">
                    {{ __('editor.reply_quote', ['date' => $receivedAt, 'name' => $contact->name], $mailLocale) }}
                </div>
                <div style="font-size:13px;line-height:20px;color:#475569;">
                    {!! nl2br(e((string) $contact->message)) !!}
                </div>
            </td>
        </tr>
    </table>
@endsection
